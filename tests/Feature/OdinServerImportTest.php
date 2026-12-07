<?php

namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\OdinPageFixture;
use Tests\TestCase;

final class OdinServerImportTest extends TestCase
{
    use OdinPageFixture;

    private const TOKEN = 'test-only-original-collector-token';
    private const URL = '/odin/api/v1/importaciones/servidor';
    private const SESSION = '2026-12-5-11-40-21-500-421302-1';

    private function installServer(): void
    {
        $this->installOdinPage();
        (require database_path('migrations/2026_12_05_220000_create_odin_foundation.php'))->up();
        (require database_path('migrations/2026_12_07_160000_extend_odin_server_imports.php'))->up();
        config(['odin.server' => 'operativos', 'odin.import_token_hash' => hash('sha256', self::TOKEN),
            'odin.queue_connection' => 'sync', 'odin.max_rpt_kib' => 65536, 'odin.max_expanded_rpt_kib' => 131072]);
        Storage::fake('odin');
    }

    private function headers(): array
    {
        return ['Accept' => 'application/json', 'Authorization' => 'Bearer '.self::TOKEN];
    }

    private function plain(): string
    {
        $id = self::SESSION;
        return "ODIN START $id Tanoa 850 size=15360\nODIN PLAYER $id [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n";
    }

    private function payload(string $bytes, string $filename = 'odin.rpt.gz', string $id = self::SESSION): array
    {
        return ['rpt' => UploadedFile::fake()->createWithContent($filename, $bytes),
            'odin_session_id' => $id, 'profile' => 'operativos', 'mission_name' => 'Misión original'];
    }

    public function test_original_collector_requires_its_own_token_even_when_the_page_is_public(): void
    {
        $this->installServer();
        $this->post(self::URL, [], ['Accept' => 'application/json'])->assertUnauthorized();
        $this->post(self::URL, [], ['Accept' => 'application/json', 'Authorization' => 'Bearer wrong'])->assertUnauthorized();
        config(['odin.import_token_hash' => '']);
        $this->post(self::URL, [], $this->headers())->assertUnauthorized();
        self::assertSame(0, DB::table('odin_imports')->count());
    }

    public function test_original_gzip_receipt_deduplication_and_late_closure_keep_the_same_recording_after_assignment(): void
    {
        $this->installServer();
        foreach ([
            'CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)',
            'CREATE TABLE activities (id INTEGER PRIMARY KEY, platform_id INTEGER, deleted_at TEXT)',
            'CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, deleted_at TEXT)',
            "INSERT INTO platforms VALUES (1,'Arma 3')",
            'INSERT INTO activities VALUES (1,1,NULL)',
            'INSERT INTO events VALUES (449,1,NULL)',
        ] as $sql) { DB::statement($sql); }
        // Service import is independent of page audience; viewing remains restricted.
        DB::table('pages')->where('slug', 'odin')->update(['visible_to' => json_encode(['ACTIVO'])]);
        $plain = $this->plain();
        $gzip = gzencode($plain);
        $receipt = $this->post(self::URL, $this->payload($gzip), $this->headers())->assertAccepted()->assertJsonPath('estado', 'lista')->json();
        self::assertSame($gzip, Storage::disk('odin')->get('imports/'.$receipt['id'].'.rpt'));
        $record = DB::table('odin_recordings')->first();
        self::assertNull($record->uploaded_by);
        self::assertNull($record->operation_id);
        self::assertSame('Misión original', DB::table('odin_revisions')->value('title'));
        self::assertSame(hash('sha256', $plain), DB::table('odin_imports')->value('sha256'));
        $this->getJson($receipt['status_url'], $this->headers())->assertOk()->assertJsonPath('grabaciones.0', $record->id);
        $this->getJson($receipt['status_url'])->assertUnauthorized();
        $this->get('/odin')->assertNotFound();
        $this->post(self::URL, $this->payload($plain, 'odin.rpt'), $this->headers())->assertAccepted()->assertJsonPath('id', $receipt['id']);
        self::assertSame(1, DB::table('odin_imports')->count());
        $this->artisan('odin:operativo', ['uuid' => $record->id, 'operativo' => 449])->assertSuccessful();
        $end = $plain.'ODIN END '.self::SESSION." 2 finished\n";
        $this->post(self::URL, $this->payload(gzencode($end)), $this->headers())->assertAccepted()->assertJsonPath('estado', 'lista');
        $updated = DB::table('odin_recordings')->first();
        self::assertSame($record->id, $updated->id);
        self::assertSame(449, (int) $updated->operation_id);
        self::assertNotSame($record->current_revision_id, $updated->current_revision_id);
        self::assertTrue((bool) DB::table('odin_revisions')->where('id', $updated->current_revision_id)->value('closed'));
        self::assertSame(1, DB::table('odin_recordings')->count());
        self::assertSame(2, DB::table('odin_revisions')->count());
    }

    public function test_server_rejects_bad_gzip_and_oversized_expansion_and_never_publishes_another_session(): void
    {
        $this->installServer();
        $this->post(self::URL, $this->payload(substr(gzencode($this->plain()), 0, -4)), $this->headers())->assertUnprocessable();
        $this->post(self::URL, $this->payload('not gzip'), $this->headers())->assertUnprocessable();
        config(['odin.max_expanded_rpt_kib' => 1]);
        $this->post(self::URL, $this->payload(gzencode(str_repeat('a', 2048))), $this->headers())->assertUnprocessable();
        self::assertSame(0, DB::table('odin_imports')->count());
        config(['odin.max_expanded_rpt_kib' => 131072]);
        $this->post(self::URL, $this->payload(gzencode($this->plain()), 'odin.rpt.gz', '1-2'), $this->headers())
            ->assertAccepted()->assertJsonPath('estado', 'error');
        self::assertSame(0, DB::table('odin_recordings')->count());
    }
}
