<?php

namespace Tests\Feature;

use App\Services\Statistics\CommunityMetrics;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StatisticBadge050WebRulesTest extends TestCase
{
    private function install(): void
    {
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, nick TEXT, deleted_at TEXT NULL, promo_id INTEGER NULL, status_id INTEGER NULL)');
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, activity_id INTEGER, event_status_id INTEGER, date TEXT)');
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, editor_id INTEGER, platform_id INTEGER, activity_type_id INTEGER, map_id INTEGER, campaign_id INTEGER, name TEXT)');
        DB::statement('CREATE TABLE event_status (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE activity_types (id INTEGER PRIMARY KEY, name TEXT, oficial INTEGER)');
        DB::statement('CREATE TABLE maps (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE campaign (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE slot_types (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE event_slots (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, slot_type_id INTEGER)');
        DB::statement('CREATE TABLE event_slot_history (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, action TEXT, from_slot_key TEXT NULL, to_slot_key TEXT NULL, to_slot_type_id INTEGER NULL, changed_by_user_id INTEGER NULL, created_at TEXT NULL)');
        (require database_path('migrations/2026_12_18_230000_create_statistics_badges_and_odin_metrics.php'))->up();
        config(['app.timezone'=>'Europe/Madrid']);
        DB::table('users')->insert([
            ['id'=>1,'nick'=>'Uno','promo_id'=>1],['id'=>2,'nick'=>'Dos','promo_id'=>1],['id'=>3,'nick'=>'Tres','promo_id'=>1],
        ]);
        DB::table('event_status')->insert(['id'=>1,'name'=>'FINALIZADO']);
        DB::table('activity_types')->insert([
            ['id'=>1,'name'=>'OPERACION','oficial'=>true],['id'=>2,'name'=>'CURSO','oficial'=>true],
        ]);
        DB::table('slot_types')->insert([['id'=>1,'name'=>'Instructor'],['id'=>2,'name'=>'Alumno'],['id'=>3,'name'=>'Otro']]);
        DB::table('activities')->insert([
            ['id'=>1,'activity_type_id'=>1],['id'=>2,'activity_type_id'=>2],
        ]);
        DB::table('events')->insert([
            ['id'=>1,'activity_id'=>1,'event_status_id'=>1,'date'=>'2026-12-01 20:00:00'],
            ['id'=>2,'activity_id'=>1,'event_status_id'=>1,'date'=>'2026-12-04 22:30:00'],
            ['id'=>3,'activity_id'=>2,'event_status_id'=>1,'date'=>'2026-12-05 10:00:00'],
            ['id'=>4,'activity_id'=>1,'event_status_id'=>1,'date'=>'2026-12-08 20:00:00'],
        ]);
        DB::table('event_slots')->insert([
            ['id'=>1,'event_id'=>1,'user_id'=>1,'slot_type_id'=>3],
            ['id'=>2,'event_id'=>2,'user_id'=>1,'slot_type_id'=>3],
            ['id'=>3,'event_id'=>3,'user_id'=>1,'slot_type_id'=>2],
            ['id'=>4,'event_id'=>4,'user_id'=>2,'slot_type_id'=>1],
        ]);
    }

    public function test_all_activity_slots_count_and_web_metrics_are_dynamic(): void
    {
        $this->install();
        $service=app(CommunityMetrics::class);
        $rows=collect($service->playerRows('operations',['period'=>'all']))->keyBy('id');
        self::assertSame(3.0,$rows[1]['total']); // Operation and course both count.
        self::assertSame(1.0,$rows[2]['total']);
        self::assertSame(1.0,$service->playerRows('students_slots',['period'=>'all'])[0]['total']);
        self::assertSame(1.0,$service->playerRows('courses_taught',['period'=>'all'])[0]['total']);

        // Both self-signups and administrative assignments within the window count.
        DB::table('event_slot_history')->insert([
            ['id'=>1,'event_id'=>1,'user_id'=>1,'action'=>'assigned','from_slot_key'=>null,'to_slot_key'=>'slot1','changed_by_user_id'=>1,'created_at'=>'2026-12-01 19:45:00'],
            ['id'=>2,'event_id'=>2,'user_id'=>1,'action'=>'assigned','from_slot_key'=>null,'to_slot_key'=>'slot2','changed_by_user_id'=>2,'created_at'=>'2026-12-05 10:00:00'],
            ['id'=>4,'event_id'=>4,'user_id'=>2,'action'=>'assigned','from_slot_key'=>null,'to_slot_key'=>'slot4','changed_by_user_id'=>2,'created_at'=>'2026-12-20 20:00:00'],
            ['id'=>3,'event_id'=>1,'user_id'=>3,'action'=>'unassigned','from_slot_key'=>'slot3','to_slot_key'=>null,'changed_by_user_id'=>2,'created_at'=>'2026-12-01 19:00:00'],
        ]);
        $signups=$service->playerRows('last_minute_signups',['period'=>'all']);
        self::assertCount(1,$signups);
        self::assertSame(2.0,$signups[0]['total']);
        self::assertSame(1.0,$service->playerRows('urgent_withdrawals',['period'=>'all'])[0]['total']);

        // Admin re-enrols player3 in the same event, clearing the cancellation.
        DB::table('event_slots')->insert(['id'=>5,'event_id'=>1,'user_id'=>3,'slot_type_id'=>3]);
        self::assertSame([],$service->playerRows('urgent_withdrawals',['period'=>'all']));
    }
}
