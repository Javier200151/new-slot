<?php

namespace Tests\Feature;

use App\Jobs\ProcessOdinImport;
use App\Services\Odin\OdinGlobalIntegrity;
use App\Services\Odin\OdinRptParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OdinGlobalIntegrityTest extends TestCase
{
    private function install(): void
    {
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, deleted_at TEXT NULL)');
        foreach (['2026_12_05_220000_create_odin_foundation',
            '2026_12_07_160000_extend_odin_server_imports',
            '2026_12_07_180000_add_odin_launch_policies',
            '2026_12_13_120000_extend_odin_policy_lifecycle',
            '2026_12_21_180000_create_odin_maintenance_tables'] as $name) {
            (require database_path('migrations/'.$name.'.php'))->up();
        }
        config(['odin.enabled' => true, 'odin.archive_enabled' => false, 'odin.server' => 'operativos']);
        Storage::fake('odin');
        Queue::fake();
    }

    private function recording(bool $sourceGlobal, bool $publishedGlobal, bool $authenticated = true): array
    {
        $sid = '2026-12-21-14-46-42-941-522435-1';
        $importId = (string)Str::uuid();
        $recordId = (string)Str::uuid();
        $revId = (string)Str::uuid();
        $launchId = (string)Str::uuid();
        DB::table('odin_launches')->insert([
            'id' => $launchId, 'server_id' => 'operativos', 'profile' => 'operativos',
            'collector_profile' => 'operativos', 'mission' => 'test', 'world' => 'altis',
            'activity_id' => 1, 'operation_id' => null, 'actor_id' => 1, 'enabled' => true,
            'activity_default' => true, 'state' => 'claimed', 'requested_at' => now()->subHour(),
            'expires_at' => now()->addHour(),
        ]);
        $start = "ODIN START $sid Altis 850 size=30720 launch_id=$launchId\n";
        $global = "ODIN GLOBAL $sid [1,[[3,4,5]]]\n";
        $player = "ODIN PLAYER $sid [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n";
        $end = "ODIN END $sid 10 finished\n";
        $source = $start.($sourceGlobal ? $global : '').$player.$end;
        // Canonical revision uses the same encoding as the actual parser.
        $original = $start.($publishedGlobal ? $global : '').$player.$end;
        $parsed = (new OdinRptParser())->parse($original);
        $canonical = $parsed['sessions'][0]['content'];
        DB::table('odin_imports')->insert([
            'id' => $importId, 'server_id' => 'operativos', 'sha256' => hash('sha256', $source),
            'expected_session_id' => $sid, 'source_profile' => $authenticated ? 'operativos' : null,
            'mission_name' => 'Test', 'status' => 'lista', 'uploaded_by' => null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('odin_recordings')->insert([
            'id' => $recordId, 'server_id' => 'operativos', 'odin_session_id' => $sid,
            'current_revision_id' => $revId, 'launch_id' => $authenticated ? $launchId : null,
            'uploaded_by' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('odin_revisions')->insert([
            'id' => $revId, 'recording_id' => $recordId, 'import_id' => $importId,
            'sha256' => hash('sha256', $canonical), 'title' => 'Test', 'world_id' => 'Altis',
            'duration_seconds' => 10, 'closed' => true, 'player_samples' => 1,
            'status' => 'ready', 'created_at' => now(), 'updated_at' => now(),
        ]);
        Storage::disk('odin')->put('imports/'.$importId.'.rpt', $source);
        Storage::disk('odin')->put('revisions/'.$revId.'.rpt', gzencode($canonical));
        return [$importId, $recordId];
    }

    public function test_private_global_records_are_reconciled_without_creating_another_recording(): void
    {
        $this->install();
        [$importId, $recordId] = $this->recording(true, false);
        $out = app(OdinGlobalIntegrity::class)->run();
        self::assertSame(1, $out['queued']);
        self::assertSame('pendiente', DB::table('odin_imports')->where('id', $importId)->value('status'));
        self::assertSame('reintento_encolado', DB::table('odin_global_checks')->where('import_id', $importId)->value('status'));
        self::assertSame(1, DB::table('odin_recordings')->count());
        self::assertSame(1, DB::table('odin_revisions')->count());
        self::assertSame($recordId, DB::table('odin_recordings')->value('id'));
        Queue::assertPushed(ProcessOdinImport::class, 1);
        // A second scan cannot requeue an already reserved import.
        app(OdinGlobalIntegrity::class)->run();
        Queue::assertPushed(ProcessOdinImport::class, 1);
    }

    public function test_failed_import_with_global_becomes_retryable_after_parser_update(): void
    {
        $this->install();
        [$importId] = $this->recording(true, false);
        DB::table('odin_imports')->where('id', $importId)->update([
            'status' => 'error', 'messages' => json_encode(['warnings' => ['ODIN GLOBAL: muestra antigua rechazada']]),
        ]);
        $out = app(OdinGlobalIntegrity::class)->run();
        self::assertSame(1, $out['queued']);
        self::assertSame('pendiente', DB::table('odin_imports')->where('id', $importId)->value('status'));
        Queue::assertPushed(ProcessOdinImport::class, 1);
    }

    public function test_complete_global_revision_is_verified_without_requeue(): void
    {
        $this->install();
        [$importId] = $this->recording(true, true);
        $out = app(OdinGlobalIntegrity::class)->run();
        self::assertSame(1, $out['healthy']);
        self::assertSame('correcto', DB::table('odin_global_checks')->where('import_id', $importId)->value('status'));
        Queue::assertNotPushed(ProcessOdinImport::class);
    }

    public function test_same_global_count_with_different_payload_is_not_considered_healthy(): void
    {
        $this->install();
        [$importId, $recordId] = $this->recording(true, true);
        $revisionId = DB::table('odin_recordings')->where('id', $recordId)->value('current_revision_id');
        $path = 'revisions/'.$revisionId.'.rpt';
        $body = gzdecode(Storage::disk('odin')->get($path));
        Storage::disk('odin')->put($path, gzencode(str_replace('[[3,4,5]]', '[[3,4,999]]', $body)));
        $out = app(OdinGlobalIntegrity::class)->run();
        self::assertSame(1, $out['requires_attention']);
        self::assertSame('revision_divergente', DB::table('odin_global_checks')->where('import_id', $importId)->value('status'));
        Queue::assertNotPushed(ProcessOdinImport::class);
    }

    public function test_missing_global_in_original_is_reported_but_not_retried_forever(): void
    {
        $this->install();
        [$importId] = $this->recording(false, false);
        $out = app(OdinGlobalIntegrity::class)->run();
        self::assertSame(1, $out['requires_attention']);
        self::assertSame('sin_global_origen', DB::table('odin_global_checks')->where('import_id', $importId)->value('status'));
        self::assertSame('lista', DB::table('odin_imports')->where('id', $importId)->value('status'));
        Queue::assertNotPushed(ProcessOdinImport::class);
    }
}
