<?php

namespace Tests\Feature;

use App\Models\StatisticBadge;
use App\Services\Statistics\BadgeEvidenceService;
use App\Services\Statistics\BadgeService;
use App\Services\Statistics\OdinMetricExtractor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class StatisticBadge051EvidenceTest extends TestCase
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
        (require database_path('migrations/2026_12_19_230000_add_filters_to_statistic_badges.php'))->up();
        (require database_path('migrations/2026_12_21_235500_add_odin_badge_audit_evidence.php'))->up();
        config(['app.timezone'=>'Europe/Madrid']);
        DB::table('users')->insert([
            ['id'=>1,'nick'=>'Miliciano','promo_id'=>1],
            ['id'=>2,'nick'=>'Instructor','promo_id'=>1],
        ]);
        DB::table('event_status')->insert(['id'=>1,'name'=>'FINALIZADO']);
        DB::table('activity_types')->insert(['id'=>1,'name'=>'CURSO','oficial'=>true]);
        DB::table('slot_types')->insert([['id'=>1,'name'=>'Alumno'],['id'=>2,'name'=>'Instructor']]);
        DB::table('activities')->insert(['id'=>1,'name'=>'Curso táctico','activity_type_id'=>1]);
        DB::table('events')->insert(['id'=>1,'activity_id'=>1,'event_status_id'=>1,'date'=>'2026-12-01 20:00:00']);
        DB::table('event_slots')->insert([
            ['id'=>1,'event_id'=>1,'user_id'=>1,'slot_type_id'=>1],
            ['id'=>2,'event_id'=>1,'user_id'=>2,'slot_type_id'=>2],
        ]);
    }

    public function test_audit_selector_only_lists_players_with_data_for_saved_metric_and_filters(): void
    {
        $this->install();
        $badge = StatisticBadge::query()->where('slug', 'aprendiz')->firstOrFail();
        $service = app(BadgeEvidenceService::class);
        self::assertSame([1 => 'Miliciano'], $service->auditUsers($badge));
        $badge->filter_activity_type = 999;
        self::assertSame([], $service->auditUsers($badge));
    }

    public function test_student_award_is_assigned_from_current_orbat_and_its_activity_is_auditable(): void
    {
        $this->install();
        $badge=StatisticBadge::query()->where('slug','aprendiz')->firstOrFail();
        self::assertNull($badge->holder_id);
        // This is the user-facing path that previously displayed "Sin adjudicar" despite a ranking.
        iterator_to_array(app(BadgeService::class)->visible(null));
        self::assertSame(1,(int)$badge->fresh()->holder_id);
        self::assertSame(1.0,(float)$badge->fresh()->holder_value);
        $audit=app(BadgeEvidenceService::class)->report($badge,1);
        self::assertSame(1.0,$audit['total']);
        self::assertCount(1,$audit['entries']);
        self::assertSame('Curso táctico',$audit['entries'][0]['activity']);
        self::assertStringContainsString('ALUMNO',$audit['entries'][0]['reason']);
        self::assertSame('ORBAT',$audit['entries'][0]['source']);
    }

    public function test_late_admin_unassignment_explains_the_event_and_actor(): void
    {
        $this->install();
        DB::table('activity_types')->insert(['id'=>2,'name'=>'OPERACION','oficial'=>true]);
        DB::table('activities')->insert(['id'=>2,'name'=>'Operativo de prueba','activity_type_id'=>2]);
        DB::table('events')->insert(['id'=>2,'activity_id'=>2,'event_status_id'=>1,'date'=>'2026-12-02 20:00:00']);
        DB::table('event_slot_history')->insert([
            'id'=>1,'event_id'=>2,'user_id'=>2,'action'=>'unassigned',
            'from_slot_key'=>'slot2','to_slot_key'=>null,'changed_by_user_id'=>1,
            'created_at'=>'2026-12-02 19:35:00',
        ]);
        $badge=StatisticBadge::query()->where('slug','ultimo')->firstOrFail();
        $report=app(BadgeEvidenceService::class)->report($badge,2);
        self::assertSame(1.0,$report['total']);
        self::assertCount(1,$report['entries']);
        self::assertSame('Operativo de prueba',$report['entries'][0]['activity']);
        self::assertSame('HISTORIAL ORBAT',$report['entries'][0]['source']);
        self::assertStringContainsString('Miliciano',$report['entries'][0]['proof'][0]['detail']);
        self::assertStringContainsString('19:35:00',$report['entries'][0]['proof'][0]['detail']);
    }

    public function test_migrated_withdrawals_over_24_hours_are_excluded_from_ranking_and_audit(): void
    {
        $this->install();
        DB::table('activity_types')->insert(['id'=>2,'name'=>'OPERACION','oficial'=>true]);
        DB::table('activities')->insert([
            ['id'=>2,'name'=>'Operativo antiguo','activity_type_id'=>2],
            ['id'=>3,'name'=>'Operativo valido','activity_type_id'=>2],
            ['id'=>4,'name'=>'Operativo mas de 24 horas','activity_type_id'=>2],
            ['id'=>5,'name'=>'Operativo antes de la ventana','activity_type_id'=>2],
        ]);
        DB::table('events')->insert([
            ['id'=>2,'activity_id'=>2,'event_status_id'=>1,'date'=>'2025-09-23 20:00:00'],
            ['id'=>3,'activity_id'=>3,'event_status_id'=>1,'date'=>'2026-09-23 20:00:00'],
            ['id'=>4,'activity_id'=>4,'event_status_id'=>1,'date'=>'2026-09-23 20:00:00'],
            ['id'=>5,'activity_id'=>5,'event_status_id'=>1,'date'=>'2026-09-23 20:00:00'],
        ]);
        DB::table('event_slot_history')->insert([
            // Old migration: withdrawn almost one year after the event. Never scores.
            ['id'=>1,'event_id'=>2,'user_id'=>2,'action'=>'unassigned','from_slot_key'=>'s1','to_slot_key'=>null,'changed_by_user_id'=>1,'created_at'=>'2026-09-04 09:24:03'],
            // Upper boundary is inclusive; administrator unassignments also score.
            ['id'=>2,'event_id'=>3,'user_id'=>2,'action'=>'unassigned','from_slot_key'=>'s2','to_slot_key'=>null,'changed_by_user_id'=>1,'created_at'=>'2026-09-24 20:00:00'],
            ['id'=>3,'event_id'=>4,'user_id'=>2,'action'=>'unassigned','from_slot_key'=>'s3','to_slot_key'=>null,'changed_by_user_id'=>1,'created_at'=>'2026-09-24 20:00:01'],
            ['id'=>4,'event_id'=>5,'user_id'=>2,'action'=>'unassigned','from_slot_key'=>'s4','to_slot_key'=>null,'changed_by_user_id'=>1,'created_at'=>'2026-09-23 17:59:59'],
        ]);
        $badge=StatisticBadge::query()->where('slug','ultimo')->firstOrFail();
        $report=app(BadgeEvidenceService::class)->report($badge,2);
        self::assertSame(1.0,$report['total']);
        self::assertCount(1,$report['entries']);
        self::assertSame('Operativo valido',$report['entries'][0]['activity']);
        self::assertStringContainsString('24 horas',$report['entries'][0]['reason']);
        self::assertStringContainsString('Miliciano',$report['entries'][0]['proof'][0]['detail']);
    }

    public function test_migrated_signups_are_excluded_from_ranking_and_audit(): void
    {
        $this->install();
        DB::table('activity_types')->insert(['id'=>2,'name'=>'OPERACION','oficial'=>true]);
        DB::table('activities')->insert(['id'=>2,'name'=>'Operativo','activity_type_id'=>2]);
        DB::table('events')->insert([
            ['id'=>2,'activity_id'=>2,'event_status_id'=>1,'date'=>'2026-12-02 20:00:00'],
            ['id'=>3,'activity_id'=>2,'event_status_id'=>1,'date'=>'2024-04-27 23:00:00'],
        ]);
        DB::table('event_slots')->insert([
            ['id'=>3,'event_id'=>2,'user_id'=>1,'slot_type_id'=>2],
            ['id'=>4,'event_id'=>3,'user_id'=>1,'slot_type_id'=>2],
        ]);
        DB::table('event_slot_history')->insert([
            ['id'=>1,'event_id'=>2,'user_id'=>1,'action'=>'assigned','from_slot_key'=>null,'to_slot_key'=>'s1','changed_by_user_id'=>2,'created_at'=>'2026-12-03 20:00:00'],
            ['id'=>2,'event_id'=>3,'user_id'=>1,'action'=>'assigned','from_slot_key'=>null,'to_slot_key'=>'s1','changed_by_user_id'=>2,'created_at'=>'2026-09-14 01:04:56'],
        ]);
        $badge=StatisticBadge::query()->where('slug','ultimo')->firstOrFail();
        $badge->metric='last_minute_signups';
        $report=app(BadgeEvidenceService::class)->report($badge,1);
        self::assertSame(1.0,$report['total']);
        self::assertCount(1,$report['entries']);
        self::assertSame(2,(int)$report['entries'][0]['event_id']);
        self::assertStringContainsString('Instructor',$report['entries'][0]['proof'][0]['detail']);
    }

    public function test_evidence_column_is_optional_and_no_public_view_is_changed(): void
    {
        $this->install();
        self::assertTrue(Schema::hasColumn('odin_statistics_players','evidence'));
        self::assertStringContainsString('Auditoría de puntuación',file_get_contents(app_path('Filament/Resources/StatisticBadges/StatisticBadgeResource.php')));
        $view = file_get_contents(resource_path('views/filament/resources/statistic-badges/audit.blade.php'));
        self::assertStringContainsString('wire:model.live.number="auditUserId"', $view);
        self::assertStringContainsString('audit-summary', $view);
        self::assertStringContainsString('audit-records', $view);
        self::assertStringContainsString('audit-proof-list', $view);
    }

    public function test_unconscious_recovery_and_fragmentation_events_keep_real_minutes(): void
    {
        $rows = [
            ['PLAYER',[1,1,'Rylod','Alpha',[0,0,0],[0,1,0],[],[],['Consciente'],'',[]]],
            ['EVENT',[2,1,'launch','L109A1 Frag',[0,0,0],[0,0,0],['frag','white','proj1',1,[],'thrown',[],false,false]]],
            ['EVENT',[3,1,'ordnance','L109A1 Frag',[0,0,0],[1,0,0],['frag','white','proj1',1,[],'thrown',[],false,false]]],
            ['PLAYER',[4,1,'Rylod','Alpha',[0,0,0],[0,1,0],[],[],['Inconsciente'],'',[]]],
            ['PLAYER',[45,1,'Rylod','Alpha',[0,0,0],[0,1,0],[],[],['Consciente'],'',[]]],
        ];
        $stream=fopen('php://temp','w+b');
        fwrite($stream,"ODIN START 1-2-3 mapa 150 bob1 ordnance2 medical2\n");
        foreach($rows as [$kind,$row])fwrite($stream,'ODIN '.$kind.' 1-2-3 '.json_encode($row,JSON_THROW_ON_ERROR)."\n");
        fwrite($stream,"ODIN END 1-2-3 50 end\n"); rewind($stream);
        try{$parsed=(new OdinMetricExtractor())->extract($stream);}finally{fclose($stream);}
        $player=$parsed['players'][1];
        self::assertSame(1,$player['metrics']['unconscious']);
        self::assertSame(1,$player['metrics']['recoveries']);
        self::assertSame(1,$player['metrics']['explosion']);
        self::assertSame(1,$player['metrics']['frag']);
        self::assertSame(4.0,(float)$player['evidence']['explosion'][0]['t']);
        self::assertSame(45.0,(float)$player['evidence']['recoveries'][0]['t']);
        self::assertSame(2.0,(float)$player['evidence']['frag'][0]['t']);
    }
}
