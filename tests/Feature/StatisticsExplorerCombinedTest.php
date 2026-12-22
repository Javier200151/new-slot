<?php

namespace Tests\Feature;

use App\Services\Statistics\StatisticsExplorerService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class StatisticsExplorerCombinedTest extends TestCase
{
    private function fixture(): StatisticsExplorerService
    {
        CarbonImmutable::setTestNow('2026-12-22 09:00:00');
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, activity_id INTEGER, event_status_id INTEGER, date TEXT, name TEXT)');
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, editor_id INTEGER, platform_id INTEGER, activity_type_id INTEGER, map_id INTEGER, campaign_id INTEGER, metopa_id INTEGER, name TEXT, addons TEXT)');
        DB::statement('CREATE TABLE event_status (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE activity_types (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE event_slots (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, slot_group TEXT, slot_type_id INTEGER)');
        DB::statement('CREATE TABLE event_slot_history (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, to_slot_key TEXT, action TEXT, created_at TEXT, to_slot_group TEXT, to_slot_type_id INTEGER)');
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, nick TEXT, deleted_at TEXT, promo_id INTEGER, status_id INTEGER)');
        DB::statement('CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE maps (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE campaign (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE slot_types (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE metopas (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE metopa_user (metopa_id INTEGER, user_id INTEGER, assigned_at TEXT, deleted_at TEXT)');
        DB::statement('CREATE TABLE addons (id INTEGER PRIMARY KEY, name TEXT, active INTEGER DEFAULT 1)');
        DB::table('event_status')->insert([['id'=>1,'name'=>'FINALIZADO'],['id'=>2,'name'=>'CANCELADO']]);
        DB::table('activity_types')->insert([['id'=>1,'name'=>'OPERACIÓN'],['id'=>2,'name'=>'CURSO']]);
        DB::table('users')->insert([
            ['id'=>1,'nick'=>'Alfa','deleted_at'=>null,'promo_id'=>1,'status_id'=>1],
            ['id'=>2,'nick'=>'Bravo','deleted_at'=>null,'promo_id'=>1,'status_id'=>1],
            ['id'=>3,'nick'=>'Charlie','deleted_at'=>null,'promo_id'=>1,'status_id'=>1],
        ]);
        DB::table('metopas')->insert([['id'=>5,'name'=>'CICU']]);
        DB::table('activities')->insert([
            ['id'=>1,'name'=>'Operativo A','activity_type_id'=>1,'metopa_id'=>null,'addons'=>'{"addon_ids":[8,9]}'],
            ['id'=>2,'name'=>'Curso B','activity_type_id'=>2,'metopa_id'=>5,'addons'=>'{"addon_ids":[9]}'],
        ]);
        DB::table('addons')->insert([['id'=>8,'name'=>'Addon 8','active'=>1],['id'=>9,'name'=>'Addon 9','active'=>0],['id'=>10,'name'=>'Addon 10 sin uso','active'=>1]]);
        DB::table('events')->insert([
            ['id'=>1,'activity_id'=>1,'event_status_id'=>1,'date'=>'2026-12-15 20:00:00','name'=>'Operativo 1'],
            ['id'=>2,'activity_id'=>1,'event_status_id'=>1,'date'=>'2026-12-18 20:00:00','name'=>'Operativo 2'],
            ['id'=>3,'activity_id'=>2,'event_status_id'=>1,'date'=>'2026-12-16 20:00:00','name'=>'Curso 3'],
            ['id'=>4,'activity_id'=>1,'event_status_id'=>2,'date'=>'2026-12-17 20:00:00','name'=>'Cancelado'],
        ]);
        DB::table('slot_types')->insert([['id'=>1,'name'=>'Fusilero'],['id'=>2,'name'=>'Médico']]);
        DB::table('event_slots')->insert([
            ['id'=>1,'event_id'=>1,'user_id'=>1,'slot_group'=>'JAGUAR','slot_type_id'=>1],
            ['id'=>2,'event_id'=>1,'user_id'=>2,'slot_group'=>'JAGUAR','slot_type_id'=>1],
            ['id'=>3,'event_id'=>1,'user_id'=>3,'slot_group'=>'PUMA','slot_type_id'=>2],
            ['id'=>4,'event_id'=>2,'user_id'=>1,'slot_group'=>'JAGUAR','slot_type_id'=>1],
            ['id'=>5,'event_id'=>2,'user_id'=>2,'slot_group'=>'JAGUAR','slot_type_id'=>2],
            ['id'=>6,'event_id'=>3,'user_id'=>1,'slot_group'=>'FORMACION','slot_type_id'=>2],
            ['id'=>7,'event_id'=>4,'user_id'=>1,'slot_group'=>'JAGUAR','slot_type_id'=>1],
            ['id'=>8,'event_id'=>4,'user_id'=>2,'slot_group'=>'JAGUAR','slot_type_id'=>1],
        ]);
        DB::table('metopa_user')->insert([
            ['metopa_id'=>1,'user_id'=>1,'assigned_at'=>'2026-01-01 11:00:00','deleted_at'=>null],
            ['metopa_id'=>2,'user_id'=>1,'assigned_at'=>'2026-02-01 11:00:00','deleted_at'=>null],
            ['metopa_id'=>1,'user_id'=>2,'assigned_at'=>'2025-01-01 11:00:00','deleted_at'=>null],
            ['metopa_id'=>3,'user_id'=>3,'assigned_at'=>'2026-05-01 11:00:00','deleted_at'=>'2026-06-01 11:00:00'],
        ]);
        return new StatisticsExplorerService();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    public function test_companions_are_from_the_same_squad_and_cancelled_events_are_excluded(): void
    {
        $service = $this->fixture();
        $rows = $service->explore(['analysis'=>'companions','user'=>1,'period'=>'year'])['rows'];
        self::assertCount(1, $rows);
        self::assertSame('Bravo', $rows[0]['label']);
        self::assertSame(2, $rows[0]['total']);
        $shared = $service->explore(['analysis'=>'shared_squads','user'=>1,'other_user'=>2,'period'=>'year'])['rows'];
        self::assertCount(2, $shared);
        self::assertSame([1,1], array_column($shared, 'total'));
        self::assertSame([], $service->explore(['analysis'=>'shared_squads','user'=>1,'other_user'=>3])['rows']);
        $global = $service->explore(['analysis'=>'companions','period'=>'year'])['rows'];
        self::assertSame('Alfa + Bravo', $global[0]['label']);
        self::assertSame(2, $global[0]['total']);
    }

    public function test_weekday_and_role_filters_are_combined(): void
    {
        $service = $this->fixture();
        $tuesdays = $service->explore(['analysis'=>'participants','weekday'=>2,'user'=>1,'role'=>1,'period'=>'year'])['rows'];
        self::assertCount(1, $tuesdays);
        self::assertSame(1, $tuesdays[0]['total']);
        $fridays = $service->explore(['analysis'=>'participants','weekday'=>5,'user'=>1,'role'=>1,'period'=>'year'])['rows'];
        self::assertCount(1, $fridays);
        self::assertSame(1, $fridays[0]['total']);
    }

    public function test_courses_events_maps_and_addons_filters_use_real_data(): void
    {
        $service = $this->fixture();
        $courses = $service->explore(['analysis'=>'activities','activity_type'=>2,'period'=>'year'])['rows'];
        self::assertCount(1, $courses);
        self::assertSame('Curso B', $courses[0]['label']);
        self::assertSame(1, $courses[0]['total']);
        $addon = $service->explore(['analysis'=>'activities','addon'=>8,'period'=>'year'])['rows'];
        self::assertCount(1, $addon);
        self::assertSame('Operativo A', $addon[0]['label']);
        self::assertSame(2, $addon[0]['total']);
        self::assertCount(3, $service->explore(['analysis'=>'event_list','period'=>'year'])['rows']);
        $courseCounts = $service->explore(['analysis'=>'courses_frequency','period'=>'year'])['rows'];
        self::assertCount(1, $courseCounts);
        self::assertSame(1,$courseCounts[0]['total']);
        self::assertSame('CICU - Curso B', $courseCounts[0]['label']);
        $addonCounts = $service->explore(['analysis'=>'addons_frequency','period'=>'year','addons_active_only'=>0])['rows'];
        self::assertSame('Addon 9',$addonCounts[0]['label']);
        self::assertSame(3,$addonCounts[0]['total']);
        $specific = $service->explore(['analysis'=>'event_players','event'=>1,'period'=>'year'])['rows'];
        self::assertCount(3, $specific);
        self::assertSame(0, count($service->explore(['analysis'=>'activities','period'=>'year_2025'])['rows']));
    }

    public function test_metopas_use_award_date_not_event_date_and_ignore_deleted(): void
    {
        $service = $this->fixture();
        $rows = $service->explore(['analysis'=>'metopas','period'=>'year'])['rows'];
        self::assertCount(1, $rows);
        self::assertSame('Alfa', $rows[0]['label']);
        self::assertSame(2, $rows[0]['total']);
        self::assertCount(2, $service->explore(['analysis'=>'metopas','period'=>'all'])['rows']);
        $comparison = $service->explore(['analysis'=>'metopas','period'=>'year','compare_period'=>'year_2025'])['rows'];
        self::assertCount(2,$comparison);
        self::assertSame(2,$comparison[0]['total']);
        self::assertSame(0.0,$comparison[0]['compare_total']);
    }

    public function test_addon_activity_filters_keep_only_active_and_hide_unused_by_default(): void
    {
        $service = $this->fixture();
        $active = $service->explore(['analysis'=>'addons_frequency','period'=>'year'])['rows'];
        self::assertSame(['Addon 8'], array_column($active, 'label'));
        self::assertSame([2], array_column($active, 'total'));

        $withZeros = $service->explore(['analysis'=>'addons_frequency','period'=>'year','addons_include_unused'=>1])['rows'];
        self::assertSame(['Addon 8', 'Addon 10 sin uso'], array_column($withZeros, 'label'));
        self::assertSame([2,0], array_column($withZeros, 'total'));

        $allUsed = $service->explore(['analysis'=>'addons_frequency','period'=>'year','addons_active_only'=>0])['rows'];
        self::assertSame(['Addon 9', 'Addon 8'], array_column($allUsed, 'label'));
        self::assertSame([3,2], array_column($allUsed, 'total'));
    }

    public function test_views_offer_chart_modes_exports_and_keep_medals_separate(): void
    {
        $view = file_get_contents(resource_path('views/statistics/advanced-workbench.blade.php'));
        $index = file_get_contents(resource_path('views/statistics/index.blade.php'));
        self::assertStringContainsString('other_user', $view);
        self::assertStringContainsString('adv-domain', $view);
        self::assertStringContainsString('adv-event', $view);
        self::assertStringContainsString('name="addon"', $view);
        self::assertStringContainsString('data-sqa-chart-select', $view);
        self::assertStringContainsString('data-sqa-csv', $view);
        self::assertStringContainsString('data-sqa-png', $view);
        self::assertStringContainsString("@include('statistics.badge-ranking-catalog')", $index);
        self::assertStringContainsString("@include('statistics.advanced-workbench')", $index);
        self::assertFileExists(public_path('js/sqa-statistics-charts.js'));
    }
}
