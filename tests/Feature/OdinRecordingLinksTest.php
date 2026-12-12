<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Services\Odin\OdinRecordingLinks;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\OdinPageFixture;
use Tests\TestCase;

final class OdinRecordingLinksTest extends TestCase
{
    use OdinPageFixture;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.timezone' => 'Europe/Madrid']);
        date_default_timezone_set('Europe/Madrid');
        $this->installOdinPage();
        foreach ([
            'CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)',
            'CREATE TABLE activities (id INTEGER PRIMARY KEY, platform_id INTEGER, deleted_at TEXT)',
            'CREATE TABLE event_status (id INTEGER PRIMARY KEY, name TEXT)',
            'CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, event_status_id INTEGER, date TEXT, end_date TEXT, duration INTEGER, deleted_at TEXT)',
            'CREATE TABLE odin_launches (id TEXT PRIMARY KEY, activity_id INTEGER, state TEXT, enabled INTEGER)',
            'CREATE TABLE odin_recordings (id TEXT PRIMARY KEY, operation_id INTEGER, launch_id TEXT, odin_session_id TEXT, current_revision_id TEXT, is_hidden INTEGER NOT NULL DEFAULT 0, updated_at TEXT)',
            'CREATE TABLE odin_revisions (id TEXT PRIMARY KEY, recording_id TEXT, title TEXT, world_id TEXT, world_size_m INTEGER, started_at TEXT, duration_seconds REAL, closed INTEGER, status TEXT, player_samples INTEGER)',
        ] as $sql) { DB::statement($sql); }
        DB::table('platforms')->insert([['id' => 1, 'name' => 'Arma 3'], ['id' => 2, 'name' => 'Reforger']]);
        DB::table('activities')->insert([['id' => 10, 'platform_id' => 1], ['id' => 20, 'platform_id' => 1], ['id' => 30, 'platform_id' => 2]]);
        DB::table('event_status')->insert(['id' => 1, 'name' => 'FINALIZADO']);
        foreach ([[1,10,'08'], [2,10,'09'], [3,20,'08'], [4,30,'08']] as [$id,$activity,$day]) {
            DB::table('events')->insert(['id' => $id, 'activity_id' => $activity, 'event_status_id' => 1,
                'date' => "2026-12-$day 20:00:00", 'end_date' => "2026-12-$day 22:30:00", 'duration' => 150]);
        }
    }

    private function recording(?int $event, string $start, int $duration = 10800, ?int $activity = null, string $status = 'ready'): string
    {
        $id = (string) Str::uuid();
        $revision = (string) Str::uuid();
        $launch = $activity === null ? null : (string) Str::uuid();
        if ($launch) { DB::table('odin_launches')->insert(['id' => $launch, 'activity_id' => $activity, 'state' => 'claimed', 'enabled' => true]); }
        DB::table('odin_recordings')->insert(['id' => $id, 'operation_id' => $event, 'launch_id' => $launch, 'odin_session_id' => $id, 'current_revision_id' => $revision]);
        DB::table('odin_revisions')->insert(['id' => $revision, 'recording_id' => $id, 'title' => 'Test <safe>',
            'started_at' => $start, 'duration_seconds' => $duration, 'closed' => true, 'status' => $status, 'player_samples' => 1]);
        return $id;
    }

    public function test_optional_recording_links_fail_closed_when_catalog_query_fails(): void
    {
        DB::statement('ALTER TABLE odin_recordings DROP COLUMN is_hidden');
        $links = new OdinRecordingLinks;
        $links->prime([10]);
        self::assertFalse($links->allowed());
        self::assertTrue($links->forActivity(10)->isEmpty());
        self::assertFalse($links->showsTag(\App\Models\Activity::findOrFail(10)));
    }

    public function test_latest_activity_recording_is_not_borrowed_by_an_earlier_event(): void
    {
        $first = $this->recording(1, '2026-12-08 18:45:00'); // 19:45 Madrid -> 22:45
        $last = $this->recording(2, '2026-12-09 18:50:00');
        $other = $this->recording(3, '2026-12-08 19:00:00');
        $this->recording(4, '2026-12-08 19:00:00');
        $this->recording(2, '2026-12-10 19:00:00', 10800, null, 'review');
        $links = new OdinRecordingLinks;
        $links->prime([10,20,30]);
        self::assertSame([$last, $first], $links->forActivity(10)->pluck('id')->all());
        self::assertSame([$first], $links->forEvent(Event::findOrFail(1))->pluck('id')->all());
        self::assertSame([$last], $links->forEvent(Event::findOrFail(2))->pluck('id')->all());
        self::assertSame([$other], $links->forActivity(20)->pluck('id')->all());
        self::assertTrue($links->forActivity(30)->isEmpty());
        self::assertStringContainsString('/odin?grabacion='.$last, OdinRecordingLinks::url($links->forActivity(10)->first()));
        $this->get('/odin?grabacion='.$last)->assertOk();
        $this->getJson('/odin/api/v1/partidas/'.$last)->assertOk()->assertJsonPath('id', $last);
        $list = (string) $links->listing(Event::findOrFail(1));
        self::assertStringContainsString('grabacion='.$first, $list);
        self::assertStringNotContainsString('grabacion='.$last, $list);
        self::assertStringContainsString('Test &lt;safe&gt;', $list);
    }

    public function test_recording_detail_exposes_only_visible_assigned_slots_of_its_event(): void
    {
        DB::statement('ALTER TABLE events ADD COLUMN orbat TEXT');
        DB::statement('CREATE TABLE event_slots (id INTEGER PRIMARY KEY, event_id INTEGER, slot_key TEXT, user_id INTEGER, ally_id INTEGER, ally_nickname TEXT)');
        DB::statement('CREATE TABLE slot_types (id INTEGER PRIMARY KEY, name TEXT, image TEXT)');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, nick TEXT, deleted_at TEXT)');
        DB::table('users')->insert(['id' => 101, 'nick' => 'Falcon']);
        DB::table('slot_types')->insert(['id' => 1, 'name' => 'Fusilero', 'image' => 'slots/rifle.png']);
        DB::table('events')->where('id', 1)->update(['orbat' => json_encode(['groups' => [
            ['name' => 'ALPHA 2-1', 'slots' => [
                ['slot_key' => 'visible', 'name' => 'Fusilero', 'slot_type_id' => 1],
                ['slot_key' => 'hidden', 'name' => 'Oculto', 'slot_type_id' => 1, 'visible' => false],
            ]],
            ['name' => 'Oculto', 'visible' => false, 'slots' => [
                ['slot_key' => 'hidden-group', 'name' => 'Otro', 'slot_type_id' => 1],
            ]],
        ]])]);
        foreach (['visible', 'hidden', 'hidden-group'] as $key) {
            DB::table('event_slots')->insert(['event_id' => 1, 'slot_key' => $key, 'user_id' => 101]);
        }
        $id = $this->recording(1, '2026-12-08 18:45:00');
        $this->getJson('/odin/api/v1/partidas/'.$id)->assertOk()->assertJsonCount(1, 'player_slots')
            ->assertJsonPath('player_slots.0.nick', 'Falcon')->assertJsonPath('player_slots.0.name', 'Fusilero')
            ->assertJsonPath('player_slots.0.icon', '/storage/slots/rifle.png');
        $other = $this->recording(2, '2026-12-09 18:45:00');
        $this->getJson('/odin/api/v1/partidas/'.$other)->assertOk()->assertJsonCount(0, 'player_slots');
        DB::table('odin_recordings')->where('id', $id)->update(['is_hidden' => true]);
        $this->getJson('/odin/api/v1/partidas/'.$id)->assertNotFound();
    }

    public function test_hidden_recordings_are_excluded_from_public_activity_and_event_links(): void
    {
        $visible = $this->recording(1, '2026-12-08 18:45:00');
        $hidden = $this->recording(1, '2026-12-08 19:00:00');
        DB::table('odin_recordings')->where('id', $hidden)->update(['is_hidden' => true]);
        $links = new OdinRecordingLinks;
        self::assertSame([$visible], $links->forActivity(10)->pluck('id')->all());
        self::assertSame([$visible], $links->forEvent(Event::findOrFail(1))->pluck('id')->all());
    }

    public function test_overlap_supports_early_start_late_end_and_rejects_nonmatching_or_ambiguous_sessions(): void
    {
        $direct = $this->recording(1, '2026-12-08 18:55:00');
        $fallback = $this->recording(null, '2026-12-08 19:15:00', 9000, 10);
        $outside = $this->recording(1, '2026-12-08 17:00:00', 300);
        $wrongEvent = $this->recording(2, '2026-12-08 19:00:00');
        $unrelated = $this->recording(null, '2026-12-08 19:00:00');
        $links = new OdinRecordingLinks;
        self::assertSame([$direct,$fallback], $links->forEvent(Event::findOrFail(1))->pluck('id')->all());
        self::assertFalse($links->forActivity(10)->pluck('id')->contains($unrelated));
        self::assertTrue($links->forActivity(10)->pluck('id')->contains($outside));
        self::assertTrue($links->forActivity(10)->pluck('id')->contains($wrongEvent));
        DB::table('events')->where('id', 2)->update(['date' => '2026-12-08 21:00:00', 'end_date' => '2026-12-08 23:00:00']);
        self::assertSame([$direct], (new OdinRecordingLinks)->forEvent(Event::findOrFail(1))->pluck('id')->all());
    }

    public function test_frontend_tag_links_to_latest_activity_or_specific_event(): void
    {
        $first = $this->recording(1, '2026-12-08 18:45:00');
        $last = $this->recording(2, '2026-12-09 18:45:00');
        $activity = \App\Models\Activity::findOrFail(10);
        $activityTag = view('odin.tag', ['activity' => $activity])->render();
        $eventTag = view('odin.tag', ['activity' => $activity, 'odinEvent' => Event::findOrFail(1)])->render();
        self::assertStringContainsString('grabacion='.$last, $activityTag);
        self::assertStringContainsString('grabacion='.$first, $eventTag);
        self::assertStringNotContainsString('grabacion='.$last, $eventTag);
    }

    public function test_page_audience_controls_links_and_lists(): void
    {
        $this->recording(1, '2026-12-08 19:00:00');
        DB::table('pages')->where('slug', 'odin')->update(['visible_to' => json_encode(['ACTIVO'])]);
        $links = new OdinRecordingLinks;
        self::assertTrue($links->forActivity(10)->isEmpty());
        self::assertTrue($links->forEvent(Event::findOrFail(1))->isEmpty());
        $this->get('/odin')->assertNotFound();
    }
}
