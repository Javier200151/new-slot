<?php

namespace Tests\Feature;

use App\Services\Odin\OdinImportService;
use App\Services\Odin\OdinRptParser;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OdinImportServiceTest extends TestCase
{
    public function test_invalid_global_does_not_publish_partial_replay_and_unknown_kind_is_reported(): void
    {
        $previous = config('database.default');
        config(['database.connections.odin_import_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection('odin_import_test');
        Storage::fake('odin');
        try {
            (require database_path('migrations/2026_12_05_220000_create_odin_foundation.php'))->up();
            $session = '2026-12-21-11-19-36-440-483787-1';
            $base = "ODIN START $session Tanoa 850 global1\n".
                "ODIN PLAYER $session [1,1,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n";
            $bad = $base."ODIN GLOBAL $session [2,\"entity\",\"class\",\"untrusted\",[1,2,3],0,[0,0,0],true,\"WEST\",\"\",\"M2\",1]\n";
            $import = static function (string $contents): string {
                $id = (string) Str::uuid();
                DB::table('odin_imports')->insert([
                    'id' => $id, 'server_id' => 'operativos', 'sha256' => hash('sha256', $contents),
                    'uploaded_by' => 1, 'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
                ]);
                Storage::disk('odin')->put('imports/'.$id.'.rpt', $contents);
                (new OdinImportService)->process($id, new OdinRptParser);
                return $id;
            };
            $first = $import($bad);
            self::assertSame('error', DB::table('odin_imports')->where('id', $first)->value('status'));
            self::assertSame(0, DB::table('odin_revisions')->count());
            self::assertSame(0, DB::table('odin_recordings')->count());
            self::assertSame($bad, Storage::disk('odin')->get('imports/'.$first.'.rpt'));
            self::assertStringContainsString('ODIN GLOBAL', DB::table('odin_imports')->where('id', $first)->value('messages'));

            $good = $base."ODIN GLOBAL $session [2,\"entity\",\"B_HMG_01_high_F\",\"vehicle\",[1,2,3],0,[0,0,0],true,\"WEST\",\"\",\"M2\",1]\n".
                "ODIN SENSOR_V2 $session [3,\"private\"]\n";
            $second = $import($good);
            self::assertSame('lista', DB::table('odin_imports')->where('id', $second)->value('status'));
            self::assertSame(1, DB::table('odin_revisions')->count());
            $messages = json_decode(DB::table('odin_imports')->where('id', $second)->value('messages'), true);
            self::assertStringContainsString('SENSOR_V2=1', implode(' ', $messages['warnings']));
            $revision = DB::table('odin_recordings')->value('current_revision_id');
            $canonical = Storage::disk('odin')->get('revisions/'.$revision.'.rpt');
            self::assertStringContainsString('ODIN GLOBAL', gzdecode($canonical) ?: $canonical);
            self::assertStringNotContainsString('SENSOR_V2', gzdecode($canonical) ?: $canonical);
            self::assertSame($good, Storage::disk('odin')->get('imports/'.$second.'.rpt'));
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('odin_import_test');
        }
    }

    public function test_import_retries_extensions_and_divergences_preserve_recording_uuid(): void
    {
        $previous = config('database.default');
        config(['database.connections.odin_import_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        DB::setDefaultConnection('odin_import_test');
        Storage::fake('odin');
        try {
            $migration = require database_path('migrations/2026_12_05_220000_create_odin_foundation.php');
            $migration->up();
            $parser = new OdinRptParser;
            $service = new OdinImportService;
            $id = '2026-12-5-11-40-21-500-421302-1';
            $player = fn ($t) => 'ODIN PLAYER '.$id.' ['.$t.',1,"Test","Alpha",[1,2,3],[0,1,0],[]]'."\n";
            $base = "ODIN START $id Tanoa 850 size=15360\n".$player(1);
            $import = function ($source) use ($service, $parser): string {
                $id = (string) Str::uuid();
                DB::table('odin_imports')->insert([
                    'id' => $id, 'server_id' => 'operativos', 'sha256' => hash('sha256', $source),
                    'uploaded_by' => 1, 'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
                ]);
                Storage::disk('odin')->put('imports/'.$id.'.rpt', $source);
                $service->process($id, $parser);
                self::assertSame('lista', DB::table('odin_imports')->where('id', $id)->value('status'));
                return $id;
            };
            $first = $import($base);
            $record = DB::table('odin_recordings')->first();
            $old = $record->current_revision_id;
            $service->process($first, $parser);
            self::assertSame(1, DB::table('odin_revisions')->count());
            $import($base.$player(2)."ODIN END $id 3 finished\n");
            $next = DB::table('odin_recordings')->first();
            self::assertSame($record->id, $next->id);
            self::assertNotSame($old, $next->current_revision_id);
            $import(str_replace('[1,2,3]', '[4,5,6]', $base).$player(3));
            self::assertSame($next->current_revision_id, DB::table('odin_recordings')->value('current_revision_id'));
            self::assertSame(1, DB::table('odin_revisions')->where('status', 'review')->count());
            self::assertTrue(Storage::disk('odin')->exists('revisions/'.$old.'.rpt'));
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('odin_import_test');
        }
    }
}
