<?php

namespace Tests\Feature;

use App\Services\Odin\OdinCatalog;
use Tests\TestCase;

class OdinFoundationTest extends TestCase
{
    use \Tests\Support\OdinPageFixture;
    public function test_viewer_does_not_filter_rpt_files_in_native_picker(): void
    {
        $html = \App\Services\Odin\OdinViewer::render([])->getContent();
        self::assertStringContainsString('<input id="file" type="file">', $html);
        self::assertStringContainsString('<input type="file" name="rpt" required>', $html);
        self::assertStringNotContainsString('accept=".rpt,.txt"', $html);
        self::assertStringContainsString('accept="image/png,image/jpeg,image/webp,image/avif"', $html);
    }

    public function test_failed_uploads_are_rejected_before_accessing_the_temporary_file(): void
    {
        $this->installOdinPage();
        $user = \Mockery::mock(\App\Models\User::class)->makePartial();
        $user->shouldReceive('hasRole')->with('admin')->andReturn(true);
        foreach ([UPLOAD_ERR_INI_SIZE => 413, UPLOAD_ERR_FORM_SIZE => 413, UPLOAD_ERR_PARTIAL => 422] as $error => $status) {
            $file = new \Illuminate\Http\UploadedFile('', 'test.rpt', null, $error, true);
            $request = \Illuminate\Http\Request::create('/odin/api/v1/importaciones', 'POST', [], [], ['rpt' => $file]);
            $request->setUserResolver(fn () => $user);
            try {
                (new \App\Http\Controllers\OdinImportController)->store($request);
                self::fail('La subida fallida debe rechazarse.');
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $exception) {
                self::assertSame($status, $exception->getStatusCode());
            }
        }
    }

    public function test_viewer_explains_server_upload_limits(): void
    {
        $html = \App\Services\Odin\OdinViewer::render([])->getContent();
        self::assertStringContainsString('PHP o el proxy pueden tener un límite inferior', $html);
        self::assertStringContainsString('La importación sigue en cola o procesándose', $html);
    }

    public function test_import_api_requires_authentication_without_accept_header(): void
    {
        $this->get('/odin/api/v1/importaciones/aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa')->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_metadata_does_not_expose_storage_or_import_identifiers(): void
    {
        $row = (object) [
            'id' => 'ef8c81a1-2db0-4bdb-a92f-11985ed6df5c', 'odin_session_id' => 'sample',
            'operation_id' => 449, 'title' => 'Sample', 'world_id' => 'Tanoa',
            'world_size_m' => 15360, 'started_at' => '2026-12-05 20:00:00',
            'duration_seconds' => '2746.500', 'closed' => 1,
            'revision_id' => 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa',
        ];
        $meta = OdinCatalog::metadata($row);
        self::assertSame('2026-12-05T20:00:00Z', $meta['started_at']);
        self::assertSame(2746.5, $meta['duration_seconds']);
        self::assertSame('page', $meta['visibility']);
        self::assertSame('/odin/api/v1/partidas/'.$row->id.'/contenido', $meta['content_url']);
        self::assertArrayNotHasKey('revision_id', $meta);
        self::assertSame('tactical', $meta['odin_mode'], 'Historical recordings default to Tactical');
        $row->odin_mode = 'global';
        self::assertSame('tactical', OdinCatalog::metadata($row)['odin_mode']);
        $row->odin_mode = 'unknown';
        self::assertSame('tactical', OdinCatalog::metadata($row)['odin_mode']);
    }

    public function test_catalog_includes_all_audiences_and_excludes_deleted_events_non_arma_and_unready_revisions(): void
    {
        $previous = config('database.default');
        config(['database.connections.odin_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ]]);
        \Illuminate\Support\Facades\DB::setDefaultConnection('odin_test');
        try {
            $db = \Illuminate\Support\Facades\DB::connection('odin_test');
            $this->installOdinPage();
            foreach ([
                'CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)',
                'CREATE TABLE activity_types (id INTEGER PRIMARY KEY)',
                'CREATE TABLE activities (id INTEGER PRIMARY KEY, activity_type_id INTEGER, platform_id INTEGER, deleted_at TEXT)',
                'CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, deleted_at TEXT)',
                'CREATE TABLE odin_recordings (id TEXT PRIMARY KEY, operation_id INTEGER, odin_session_id TEXT, current_revision_id TEXT, is_hidden INTEGER NOT NULL DEFAULT 0, updated_at TEXT)',
                'CREATE TABLE odin_revisions (id TEXT PRIMARY KEY, recording_id TEXT, title TEXT, world_id TEXT, world_size_m INTEGER, started_at TEXT, duration_seconds REAL, closed INTEGER, status TEXT, player_samples INTEGER)',
                "INSERT INTO platforms VALUES (1,'Arma 3'), (2,'Arma Reforger')",
                'INSERT INTO activity_types VALUES (1),(2)',
                "INSERT INTO activities VALUES (1,1,1,NULL),(2,2,1,NULL),(3,1,2,NULL),(4,1,1,'deleted')",
                "INSERT INTO events VALUES (1,1,NULL),(2,2,NULL),(3,3,NULL),(4,1,'deleted'),(5,4,NULL)",
            ] as $sql) { $db->statement($sql); }
            foreach ([1, 2, 3, 4, 5, null, 99, 1, 1] as $i => $event) {
                $id = 'r'.$i;
                $version = 'v'.$i;
                $db->table('odin_recordings')->insert(['id' => $id, 'operation_id' => $event, 'odin_session_id' => $id, 'current_revision_id' => $version]);
                $db->table('odin_revisions')->insert(['id' => $version, 'recording_id' => $id, 'title' => $id, 'status' => $i === 7 ? 'review' : 'ready', 'player_samples' => $i === 8 ? 0 : 1]);
            }
            $user = \Mockery::mock(\App\Models\User::class)->makePartial();
            $user->shouldReceive('hasRole')->with('admin')->andReturn(false);
            $user->shouldReceive('can')->with('odin.manage-visibility')->andReturn(false);
            self::assertSame(['r0', 'r1', 'r5'], (new OdinCatalog)->query($user)->orderBy('r.id')->pluck('r.id')->all());
            self::assertSame(['r0', 'r1', 'r5'], (new OdinCatalog)->query(null)->orderBy('r.id')->pluck('r.id')->all());

            $admin = \Mockery::mock(\App\Models\User::class)->makePartial();
            $admin->shouldReceive('hasRole')->with('admin')->andReturn(true);
            self::assertSame(['r0', 'r1', 'r5'], (new OdinCatalog)->query($admin)->orderBy('r.id')->pluck('r.id')->all());
            $db->table('odin_recordings')->where('id', 'r0')->update(['is_hidden' => true]);
            self::assertSame(['r1', 'r5'], (new OdinCatalog)->query($admin)->orderBy('r.id')->pluck('r.id')->all());
            self::assertSame(['r0', 'r1', 'r5'], (new OdinCatalog)->managementQuery($admin)->orderBy('r.id')->pluck('r.id')->all());
        } finally {
            \Illuminate\Support\Facades\DB::setDefaultConnection($previous);
            \Illuminate\Support\Facades\DB::purge('odin_test');
        }
    }

    public function test_revision_path_cannot_be_controlled_as_a_filesystem_path(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        OdinCatalog::revisionPath('../original.rpt');
    }

    public function test_odin_disk_is_private_and_not_served(): void
    {
        self::assertFalse(config('filesystems.disks.odin.serve'));
        self::assertSame(storage_path('app/odin-private'), config('filesystems.disks.odin.root'));
    }
}
