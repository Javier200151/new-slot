<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Status;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\Support\OdinPageFixture;
use Tests\TestCase;

final class OdinGlobalReplayAccessTest extends TestCase
{
    use OdinPageFixture;

    public function test_global_replay_is_permissioned_even_when_activity_is_configured_global(): void
    {
        $this->installOdinPage();
        foreach ([
            'CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)',
            'CREATE TABLE activities (id INTEGER PRIMARY KEY, platform_id INTEGER, odin_mode TEXT, deleted_at TEXT)',
            'CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, deleted_at TEXT)',
            'CREATE TABLE odin_recordings (id TEXT PRIMARY KEY, operation_id INTEGER, odin_session_id TEXT, current_revision_id TEXT, is_hidden INTEGER NOT NULL DEFAULT 0)',
            'CREATE TABLE odin_revisions (id TEXT PRIMARY KEY, recording_id TEXT, title TEXT, world_id TEXT, world_size_m INTEGER, started_at TEXT, duration_seconds REAL, closed INTEGER, status TEXT, player_samples INTEGER)',
            "INSERT INTO platforms VALUES (1,'Arma 3')",
            "INSERT INTO activities VALUES (1,1,'global',NULL)",
            'INSERT INTO events VALUES (1,1,NULL)',
        ] as $sql) { DB::statement($sql); }

        $id = 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa';
        $revision = 'bbbbbbbb-bbbb-4bbb-abbb-bbbbbbbbbbbb';
        DB::table('odin_recordings')->insert([
            'id' => $id, 'operation_id' => 1, 'odin_session_id' => '1-2', 'current_revision_id' => $revision,
        ]);
        DB::table('odin_revisions')->insert([
            'id' => $revision, 'recording_id' => $id, 'title' => 'Replay',
            'status' => 'ready', 'player_samples' => 1,
        ]);
        Storage::fake('odin');
        $rpt = "ODIN PLAYER 1-2 visible\nODIN GLOBAL 1-2 SECRET_POSITION\nODIN CONTACTS 1-2 spotted\n";
        Storage::disk('odin')->put('revisions/'.$revision.'.rpt', $rpt);
        config(['odin.archive_enabled' => false]);

        $content = '/odin/api/v1/partidas/'.$id.'/contenido';
        $this->get('/odin')->assertOk()->assertSee('"canViewGlobal":false', false);
        $this->getJson('/odin/api/v1/partidas/'.$id)->assertOk()->assertJsonPath('odin_mode', 'tactical');
        $guest = $this->get($content)->assertOk()->streamedContent();
        self::assertStringContainsString('ODIN CONTACTS', $guest);
        self::assertStringNotContainsString('SECRET_POSITION', $guest);
        $this->get($content.'?mode=global')->assertForbidden();

        $member = Mockery::mock(User::class)->makePartial();
        $member->id = 101;
        $member->setRelation('status', new Status(['name' => 'ACTIVO']));
        $member->shouldReceive('hasRole')->with('admin')->andReturn(false);
        $member->shouldReceive('can')->andReturn(false);
        $this->actingAs($member)->get('/odin')->assertOk()->assertSee('"canViewGlobal":false', false);
        $this->get($content.'?mode=global')->assertForbidden();

        $authorized = Mockery::mock(User::class)->makePartial();
        $authorized->id = 102;
        $authorized->setRelation('status', new Status(['name' => 'ACTIVO']));
        $authorized->shouldReceive('hasRole')->with('admin')->andReturn(false);
        $authorized->shouldReceive('can')->with('odin.view-global')->andReturn(true);
        $authorized->shouldReceive('can')->andReturn(false);
        $this->actingAs($authorized)->get('/odin')->assertOk()->assertSee('"canViewGlobal":true', false);
        $normal = $this->get($content)->assertOk()->streamedContent();
        self::assertStringNotContainsString('SECRET_POSITION', $normal);
        self::assertSame($rpt, $this->get($content.'?mode=global')->assertOk()->streamedContent());
    }

    public function test_publication_viewer_and_server_always_use_fog_of_war(): void
    {
        $viewer = file_get_contents(resource_path('odin/viewer.html'));
        self::assertIsString($viewer);
        self::assertFalse(str_contains($viewer, 'id="sqa-publish"'), 'id="sqa-publish"');
        self::assertTrue(str_contains($viewer, 'id="sqa-mode"'), 'id="sqa-mode"');
        self::assertTrue(str_contains($viewer, 'role="switch" aria-checked="false" data-mode="tactical"'), 'role="switch" aria-checked="false" data-mode="tactical"');
        self::assertTrue(str_contains($viewer, 'sqa-switch-fog'), 'sqa-switch-fog');
        self::assertTrue(str_contains($viewer, 'sqa-switch-global'), 'sqa-switch-global');
        self::assertTrue(str_contains($viewer, 'const next=session.odinMode==="global"?"tactical":"global"'), 'const next=session.odinMode==="global"?"tactical":"global"');
        self::assertTrue(str_contains($viewer, 'async function openEntry(index,stamp=null,desiredMode="tactical",playerId=null)'), 'async function openEntry(index,stamp=null,desiredMode="tactical",playerId=null)');
        self::assertTrue(str_contains($viewer, 'Este RPT no contiene muestras ODIN GLOBAL'), 'Este RPT no contiene muestras ODIN GLOBAL');
    }
}
