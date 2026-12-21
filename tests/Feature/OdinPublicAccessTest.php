<?php

namespace Tests\Feature;

use App\Models\Status;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\OdinPageFixture;
use Tests\TestCase;

final class OdinPublicAccessTest extends TestCase
{
    use OdinPageFixture;

    public function test_guest_can_replay_ready_recordings_but_not_import_or_read_originals(): void
    {
        $this->installOdinPage();
        foreach ([
            'CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)',
            'CREATE TABLE activities (id INTEGER PRIMARY KEY, platform_id INTEGER, deleted_at TEXT)',
            'CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, deleted_at TEXT)',
            'CREATE TABLE odin_recordings (id TEXT PRIMARY KEY, operation_id INTEGER, odin_session_id TEXT, current_revision_id TEXT, is_hidden INTEGER NOT NULL DEFAULT 0, updated_at TEXT)',
            'CREATE TABLE odin_revisions (id TEXT PRIMARY KEY, recording_id TEXT, title TEXT, world_id TEXT, world_size_m INTEGER, started_at TEXT, duration_seconds REAL, closed INTEGER, status TEXT, player_samples INTEGER)',
        ] as $sql) { DB::statement($sql); }
        $id = 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa';
        $revision = 'bbbbbbbb-bbbb-4bbb-abbb-bbbbbbbbbbbb';
        DB::table('odin_recordings')->insert(['id' => $id, 'odin_session_id' => 'sample', 'current_revision_id' => $revision]);
        DB::table('odin_revisions')->insert(['id' => $revision, 'recording_id' => $id, 'title' => 'Test', 'started_at' => '2026-12-07 23:30:00', 'status' => 'ready', 'player_samples' => 1]);
        Storage::fake('odin');
        Storage::disk('odin')->put('revisions/'.$revision.'.rpt', 'ODIN replay');
        Storage::disk('odin')->put('imports/'.$id.'.rpt', 'original server log');
        $this->get('/odin')->assertOk()->assertSee('"canImport":false', false);
        $this->getJson('/odin/api/v1/partidas')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/odin/api/v1/partidas/'.$id)->assertOk()->assertJsonMissingPath('revision_id');
        $response = $this->get('/odin/api/v1/partidas/'.$id.'/contenido')->assertOk();
        $this->assertSame('ODIN replay', $response->streamedContent());
        $this->get('/odin/imports/'.$id.'.rpt')->assertNotFound();
        $this->postJson('/odin/api/v1/importaciones', [])->assertUnauthorized();
        $this->getJson('/odin/api/v1/visibilidad')->assertUnauthorized();

        // A separate permission controls visibility; direct URLs are protected too.
        $user = Mockery::mock(User::class)->makePartial();
        $user->id = 901;
        $user->setRelation('status', new Status(['name' => 'ACTIVO']));
        $user->shouldReceive('hasRole')->with('admin')->andReturn(false);
        $user->shouldReceive('can')->with('odin.manage-visibility')->andReturn(false);
        $this->actingAs($user)->patchJson('/odin/api/v1/partidas/'.$id.'/visibilidad', ['hidden' => true])->assertForbidden();
        $this->getJson('/odin/api/v1/visibilidad')->assertForbidden();
        $manager = Mockery::mock(User::class)->makePartial();
        $manager->id = 902;
        $manager->setRelation('status', new Status(['name' => 'ACTIVO']));
        $manager->shouldReceive('hasRole')->with('admin')->andReturn(false);
        $manager->shouldReceive('can')->with('odin.manage-visibility')->andReturn(true);
        $audit = \Mockery::mock(\App\Services\AuditLogger::class)->shouldIgnoreMissing();
        $audit->shouldReceive('action')->once()->with('odin_recording_hidden', \Mockery::on(fn ($p) => $p['recording_id'] === $id && $p['hidden'] === true && $p['previous_hidden'] === false && auth()->id() === 902));
        $audit->shouldReceive('action')->once()->with('odin_recording_shown', \Mockery::on(fn ($p) => $p['recording_id'] === $id && $p['hidden'] === false && $p['previous_hidden'] === true && auth()->id() === 902));
        $this->app->instance(\App\Services\AuditLogger::class, $audit);
        $this->actingAs($manager)->patchJson('/odin/api/v1/partidas/'.$id.'/visibilidad', ['hidden' => true])->assertOk()->assertJsonPath('hidden', true);
        $this->getJson('/odin/api/v1/partidas')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/odin/api/v1/partidas/'.$id)->assertNotFound();
        $this->get('/odin/api/v1/partidas/'.$id.'/contenido')->assertNotFound();
        $this->getJson('/odin/api/v1/visibilidad?q=TEST&from=2026-12-08&to=2026-12-08')->assertOk()
            ->assertJsonPath('data.0.id', $id)->assertJsonPath('data.0.hidden', true)
            ->assertJsonMissingPath('data.0.content_url');
        $this->getJson('/odin/api/v1/visibilidad?q=nomatch')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/odin/api/v1/visibilidad?to=2026-12-07')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/odin/api/v1/visibilidad?from=2026-12-09&to=2026-12-08')->assertUnprocessable();
        $admin = Mockery::mock(User::class)->makePartial();
        $admin->id = 903;
        $admin->setRelation('status', new Status(['name' => 'ACTIVO']));
        $admin->shouldReceive('hasRole')->with('admin')->andReturn(true);
        $this->actingAs($admin)->getJson('/odin/api/v1/partidas')->assertOk()->assertJsonCount(0, 'data');
        $this->get('/odin/api/v1/partidas/'.$id.'/contenido')->assertNotFound();
        $this->getJson('/odin/api/v1/visibilidad')->assertOk()->assertJsonPath('data.0.hidden', true);
        $this->actingAs($user)->getJson('/odin/api/v1/partidas')->assertOk()->assertJsonCount(0, 'data');
        $this->getJson('/odin/api/v1/partidas/'.$id)->assertNotFound();
        $this->get('/odin/api/v1/partidas/'.$id.'/contenido')->assertNotFound();
        auth()->guard()->forgetUser();
        auth()->forgetGuards();
        $this->getJson('/odin/api/v1/partidas')->assertOk()->assertJsonCount(0, 'data');
        $this->get('/odin/api/v1/partidas/'.$id.'/contenido')->assertNotFound();
        $this->actingAs($manager)->patchJson('/odin/api/v1/partidas/'.$id.'/visibilidad', ['hidden' => false])->assertOk()->assertJsonPath('hidden', false);
        $this->getJson('/odin/api/v1/partidas')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->getJson('/odin/api/v1/visibilidad')->assertOk()->assertJsonPath('data.0.hidden', false);
        $this->assertSame(1, DB::table('odin_recordings')->count());
        Storage::disk('odin')->assertExists('revisions/'.$revision.'.rpt');
        auth()->guard()->forgetUser();
        auth()->forgetGuards();
        $this->getJson('/odin/api/v1/partidas/'.$id)->assertOk();

        // The same audience policy is enforced on direct APIs, not just menus.
        DB::table('pages')->where('slug', 'odin')->update(['visible_to' => json_encode(['ACTIVO'])]);
        $this->get('/odin')->assertNotFound();
        $this->getJson('/odin/api/v1/partidas')->assertNotFound();
        $this->get('/odin/api/v1/partidas/'.$id.'/contenido')->assertNotFound();
        $this->getJson('/odin/api/v1/partidas/'.$id)->assertNotFound();
    }

    public function test_import_permission_is_independent_of_view_and_admin_keeps_access(): void
    {
        $this->installOdinPage();
        config(['odin.publication_enabled' => false]);
        $actions = collect(config('newslot-permissions.groups'))->pluck('resources.odin.actions')->filter()->first();
        $this->assertSame(['import', 'manage-visibility', 'view-global'], array_keys($actions));
        foreach ([[false, false], [false, true], [true, false]] as $index => [$admin, $import]) {
            $user = Mockery::mock(User::class)->makePartial();
            $user->id = 123 + $index;
            $user->setRelation('status', new Status(['name' => 'ACTIVO']));
            $user->shouldReceive('hasRole')->with('admin')->andReturn($admin);
            $user->shouldReceive('can')->with('odin.import')->andReturn($import);
            $user->shouldReceive('can')->with('odin.manage-visibility')->andReturn(false);
            $user->shouldReceive('can')->with('odin.view-global')->andReturn(false);
            $this->actingAs($user);
            $allowed = $admin || $import;
            $this->get('/odin')->assertOk()->assertSee('"canImport":'.($allowed ? 'true' : 'false'), false);
            // Reading the viewer must not consume the separate import quota.
            for ($read = 0; $read < 5; $read++) {
                $this->get('/odin')->assertOk();
            }
            // Valid permission reaches validation; no permission fails before reading files.
            $this->postJson('/odin/api/v1/importaciones', [])->assertStatus($allowed ? 422 : 403);
        }
        DB::table('pages')->where('slug', 'odin')->update(['visible_to' => json_encode(['RECLUTA'])]);
        $this->get('/odin')->assertNotFound();
        DB::table('pages')->where('slug', 'odin')->update(['visible_to' => null, 'is_published' => false]);
        $this->get('/odin')->assertNotFound();
        $this->postJson('/odin/api/v1/importaciones', [])->assertNotFound();
    }
}
