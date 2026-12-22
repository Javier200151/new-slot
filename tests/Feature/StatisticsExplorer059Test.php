<?php

namespace Tests\Feature;

use App\Http\Controllers\PublicStatisticsController;
use App\Services\PublicStatisticsService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StatisticsExplorer059Test extends TestCase
{
    private function install(): void
    {
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, activity_id INTEGER, event_status_id INTEGER, date TEXT)');
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, editor_id INTEGER, platform_id INTEGER, activity_type_id INTEGER, map_id INTEGER, campaign_id INTEGER, metopa_id INTEGER, name TEXT)');
        DB::statement('CREATE TABLE metopas (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE event_status (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE activity_types (id INTEGER PRIMARY KEY, name TEXT, oficial INTEGER)');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, nick TEXT, deleted_at TEXT NULL, promo_id INTEGER NULL)');
        DB::statement('CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE maps (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE campaign (id INTEGER PRIMARY KEY, name TEXT)');
        CarbonImmutable::setTestNow('2026-12-22 09:00:00');
        DB::table('event_status')->insert([
            ['id'=>1,'name'=>'FINALIZADO'],
            ['id'=>2,'name'=>'CANCELADO'],
            ['id'=>3,'name'=>'ACTIVO'],
        ]);
        DB::table('activity_types')->insert([
            ['id'=>1,'name'=>'CURSO','oficial'=>1],
            ['id'=>2,'name'=>'OPERACION','oficial'=>1],
        ]);
        DB::table('metopas')->insert([['id'=>10,'name'=>'CICU']]);
        DB::table('activities')->insert([
            ['id'=>1,'name'=>'Curso A','activity_type_id'=>1,'deleted_at'=>null,'metopa_id'=>10],
            ['id'=>2,'name'=>'Curso B sin ediciones','activity_type_id'=>1,'deleted_at'=>null,'metopa_id'=>null],
            ['id'=>3,'name'=>'Operativo','activity_type_id'=>2,'deleted_at'=>null,'metopa_id'=>null],
            ['id'=>4,'name'=>'Curso borrado','activity_type_id'=>1,'deleted_at'=>'2026-01-01 00:00:00','metopa_id'=>null],
        ]);
        DB::table('events')->insert([
            ['id'=>1,'activity_id'=>1,'event_status_id'=>1,'date'=>'2026-02-01 18:00:00'],
            ['id'=>2,'activity_id'=>1,'event_status_id'=>1,'date'=>'2026-10-01 18:00:00'],
            ['id'=>3,'activity_id'=>1,'event_status_id'=>2,'date'=>'2026-11-01 18:00:00'],
            ['id'=>4,'activity_id'=>1,'event_status_id'=>1,'date'=>'2025-11-01 18:00:00'],
            ['id'=>5,'activity_id'=>1,'event_status_id'=>1,'date'=>'2027-01-01 18:00:00'],
            ['id'=>6,'activity_id'=>3,'event_status_id'=>1,'date'=>'2026-05-01 18:00:00'],
            ['id'=>7,'activity_id'=>4,'event_status_id'=>1,'date'=>'2026-05-01 18:00:00'],
            ['id'=>8,'activity_id'=>1,'event_status_id'=>3,'date'=>'2026-10-15 18:00:00'],
        ]);
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_courses_year_counts_finalized_editions_and_includes_zero(): void
    {
        $this->install();
        $rows = (new PublicStatisticsService())->courseEditionRows(['period'=>'year']);
        self::assertCount(2, $rows);
        self::assertSame('CICU - Curso A', $rows[0]['label']);
        self::assertSame(2, $rows[0]['total']);
        self::assertSame('Curso B sin ediciones', $rows[1]['label']);
        self::assertSame(0, $rows[1]['total']);
    }

    public function test_courses_historic_and_custom_periods_are_independent(): void
    {
        $this->install();
        $service = new PublicStatisticsService();
        self::assertSame(3, $service->courseEditionRows(['period'=>'all'])[0]['total']);
        self::assertSame(1, $service->courseEditionRows([
            'period'=>'custom','from'=>'2026-09-01','to'=>'2026-10-31',
        ])[0]['total']);
    }

    public function test_badge_top_ten_uses_real_position_for_logged_in_person(): void
    {
        $rows = [];
        foreach (range(1,17) as $id) $rows[] = ['id'=>$id,'label'=>'Jugador '.$id,'total'=>100-$id];
        self::assertSame(17, PublicStatisticsController::personalBadgeRow($rows,17)['rank']);
        self::assertNull(PublicStatisticsController::personalBadgeRow($rows,9));
        self::assertNull(PublicStatisticsController::personalBadgeRow($rows,null));
        self::assertNull(PublicStatisticsController::personalBadgeRow($rows,500)['rank']);
    }

    public function test_quick_links_do_not_target_badges_and_explorer_is_separate(): void
    {
        $quick = file_get_contents(resource_path('views/statistics/quick.blade.php'));
        $index = file_get_contents(resource_path('views/statistics/index.blade.php'));
        $badges = file_get_contents(resource_path('views/statistics/badge-ranking-catalog.blade.php'));
        self::assertStringNotContainsString("['badge'=>", $quick);
        self::assertStringContainsString('Todos los cursos impartidos este año', $quick);
        self::assertStringContainsString("@include('statistics.badge-ranking-catalog')", $index);
        self::assertStringContainsString("@include('statistics.explorer-metrics')", $index);
        self::assertStringContainsString('$personalBadgeRow', $badges);
    }
}
