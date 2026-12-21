<?php
namespace Tests\Feature;

use App\Models\StatisticBadge;
use App\Services\Statistics\OdinStatisticsStore;
use App\Services\Statistics\CommunityMetrics;
use App\Services\Statistics\BadgeService;
use App\Services\Statistics\OdinMetricExtractor;
use App\Services\Odin\OdinCatalog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CommunityStatisticsPersistenceTest extends TestCase
{
    private function install(): void
    {
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, nick TEXT, deleted_at TEXT NULL, promo_id INTEGER NULL)');
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, activity_id INTEGER, event_status_id INTEGER, date TEXT, name TEXT)');
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, deleted_at TEXT NULL, editor_id INTEGER, platform_id INTEGER, activity_type_id INTEGER, map_id INTEGER, campaign_id INTEGER, name TEXT)');
        DB::statement('CREATE TABLE event_status (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE activity_types (id INTEGER PRIMARY KEY, name TEXT, oficial INTEGER)');
        DB::statement('CREATE TABLE maps (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE campaign (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE slot_types (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE event_slots (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, slot_type_id INTEGER)');
        DB::statement('CREATE TABLE event_slot_history (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, action TEXT, from_slot_key TEXT NULL, to_slot_key TEXT NULL, to_slot_type_id INTEGER NULL, changed_by_user_id INTEGER NULL, created_at TEXT NULL)');
        DB::statement('CREATE TABLE odin_recordings (id TEXT PRIMARY KEY, server_id TEXT, current_revision_id TEXT, operation_id INTEGER, launch_id TEXT, uploaded_by INTEGER NULL, policy_blocked INTEGER, is_hidden INTEGER)');
        DB::statement('CREATE TABLE odin_revisions (id TEXT PRIMARY KEY, recording_id TEXT, player_samples INTEGER, import_id TEXT, started_at TEXT, duration_seconds REAL, closed INTEGER, status TEXT)');
        DB::statement('CREATE TABLE odin_imports (id TEXT PRIMARY KEY, uploaded_by INTEGER NULL, source_profile TEXT, status TEXT)');
        DB::statement('CREATE TABLE odin_launches (id TEXT PRIMARY KEY, operation_id INTEGER, enabled INTEGER, state TEXT)');
        DB::statement('CREATE TABLE odin_archive_objects (id TEXT PRIMARY KEY, kind TEXT, source_id TEXT, requested_at TEXT NULL)');
        (require database_path('migrations/2026_12_18_230000_create_statistics_badges_and_odin_metrics.php'))->up();
        config(['odin.enabled'=>true,'odin.server'=>'test','odin.archive_enabled'=>false]);
        Storage::fake('odin');
    }

    public function test_default_insignias_are_created_and_editable(): void
    {
        $this->install();
        self::assertSame(20,StatisticBadge::query()->count());
        $badge=StatisticBadge::query()->where('slug','gravedad')->firstOrFail();
        $badge->update(['name'=>'Caída libre','image_path'=>'statistic-badges/mi-medalla.webp','is_active'=>false]);
        self::assertSame('Caída libre',$badge->fresh()->name);
        self::assertFalse($badge->fresh()->is_active);
        self::assertSame('fall',$badge->fresh()->metric);
        self::assertSame(20,StatisticBadge::query()->count());
    }

    public function test_authorized_revision_is_saved_once_and_survives_local_eviction(): void
    {
        $this->install();
        DB::table('users')->insert(['id'=>1,'nick'=>'Jugador','promo_id'=>1]);
        DB::table('events')->insert(['id'=>10]);
        DB::table('event_slots')->insert(['id'=>1,'event_id'=>10,'user_id'=>1]);
        $record=(string)Str::uuid();$rev=(string)Str::uuid();$import=(string)Str::uuid();$launch=(string)Str::uuid();
        DB::table('odin_launches')->insert(['id'=>$launch,'operation_id'=>10,'enabled'=>true,'state'=>'claimed']);
        DB::table('odin_imports')->insert(['id'=>$import,'source_profile'=>'servidor','status'=>'lista']);
        DB::table('odin_recordings')->insert(['id'=>$record,'server_id'=>'test','current_revision_id'=>$rev,'operation_id'=>10,'launch_id'=>$launch,'policy_blocked'=>false,'is_hidden'=>false]);
        DB::table('odin_revisions')->insert(['id'=>$rev,'recording_id'=>$record,'player_samples'=>2,'import_id'=>$import,'started_at'=>'2026-12-15 20:00:00','duration_seconds'=>5,'closed'=>true,'status'=>'ready']);
        $path=OdinCatalog::revisionPath($rev);
        $rpt="ODIN START 1-2-3 world 850 combat bob1 combat3 medical2 ordnance2\n".
            "ODIN PLAYER 1-2-3 [1,1,\"Jugador\",\"Alpha\",[0,0,10],[0,1,0],[],[],[\"Consciente\"],\"\",[]]\n".
            "ODIN PLAYER 1-2-3 [3,1,\"Jugador\",\"Alpha\",[0,0,0],[0,1,0],[],[],[\"Inconsciente\"],\"\",[]]\n".
            "ODIN END 1-2-3 5 end\n";
        Storage::disk('odin')->put($path,$rpt);
        $service=app(OdinStatisticsStore::class);
        self::assertTrue($service->blocksEviction($rev));
        self::assertSame(1,$service->run(1,false)['processed']);
        self::assertFalse($service->blocksEviction($rev));
        self::assertSame(0,$service->run(1,false)['processed']);
        // Filament may explicitly force a single-recording recalc without duplicating contributions.
        self::assertSame(1,$service->run(1,false,$record,true)['processed']);
        self::assertSame(1,DB::table('odin_statistics_sessions')->count());
        self::assertSame(1,DB::table('odin_statistics_players')->count());
        // Upgrading the extractor reprocesses a prior version exactly once.
        DB::table('odin_statistics_sessions')->update(['algorithm'=>1]);
        self::assertTrue($service->blocksEviction($rev));
        self::assertSame(1,$service->run(1,false)['processed']);
        self::assertSame(OdinMetricExtractor::VERSION,(int)DB::table('odin_statistics_sessions')->value('algorithm'));
        self::assertSame(0,$service->run(1,false)['processed']);
        Storage::disk('odin')->delete($path);
        // An older result lacking a local recording must not be erased or invented.
        DB::table('odin_statistics_sessions')->update(['algorithm'=>1]);
        self::assertSame(0,$service->run(1,false)['processed']);
        self::assertSame(1,(int)DB::table('odin_statistics_sessions')->value('algorithm'));
        $row=DB::table('odin_statistics_players')->first();
        self::assertSame(1,(int)$row->user_id);
        self::assertSame(1,json_decode($row->metrics,true)['fall']);
        self::assertSame(1,DB::table('odin_statistics_sessions')->count());
        self::assertSame(1,DB::table('odin_statistics_players')->count());
    }

    public function test_full_ranking_query_and_refresh_use_distinct_platform_and_odin_player_aliases(): void
    {
        $this->install();
        DB::table('users')->insert(['id'=>1,'nick'=>'Jugador','promo_id'=>1]);
        DB::table('platforms')->insert(['id'=>1,'name'=>'Arma 3']);
        DB::table('activity_types')->insert(['id'=>1,'name'=>'OPERACION','oficial'=>true]);
        DB::table('event_status')->insert(['id'=>1,'name'=>'FINALIZADO']);
        DB::table('activities')->insert(['id'=>1,'editor_id'=>1,'platform_id'=>1,'activity_type_id'=>1,'name'=>'Misión']);
        DB::table('events')->insert(['id'=>10,'activity_id'=>1,'event_status_id'=>1,'date'=>now()->subDays(7)->format('Y-m-d H:i:s')]);
        DB::table('event_slots')->insert(['id'=>1,'event_id'=>10,'user_id'=>1,'slot_type_id'=>1]);

        $record=(string)Str::uuid();$rev=(string)Str::uuid();$import=(string)Str::uuid();
        DB::table('odin_imports')->insert(['id'=>$import,'status'=>'lista']);
        DB::table('odin_recordings')->insert(['id'=>$record,'server_id'=>'test','current_revision_id'=>$rev,'operation_id'=>10,'policy_blocked'=>false,'is_hidden'=>false]);
        DB::table('odin_revisions')->insert(['id'=>$rev,'recording_id'=>$record,'player_samples'=>2,'import_id'=>$import,'started_at'=>now()->subDays(7),'duration_seconds'=>3600,'closed'=>true,'status'=>'ready']);
        DB::table('odin_statistics_sessions')->insert([
            'recording_id'=>$record,'revision_id'=>$rev,'algorithm'=>OdinMetricExtractor::VERSION,'event_id'=>10,'duration_seconds'=>3600,
            'closed'=>true,'coverage'=>'{}','started_at'=>now()->subDays(7),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('odin_statistics_players')->insert([
            'recording_id'=>$record,'player_id'=>1,'user_id'=>1,
            'metrics'=>json_encode(['seconds'=>3600,'fall'=>2,'unconscious'=>2,'full_coverage'=>1,'heli_destroyed'=>3],JSON_THROW_ON_ERROR),
        ]);

        // Execute the real aggregate, including platform, event, recording and user joins.
        $metrics=app(CommunityMetrics::class);
        $rows=$metrics->playerRows('fall',['period'=>'all','platform'=>1,'user'=>1]);
        self::assertCount(1,$rows);
        self::assertSame(1,$rows[0]['id']);
        self::assertSame(2.0,$rows[0]['total']);
        self::assertSame(1.0,$metrics->playerRows('hours',['period'=>'all'])[0]['total']);
        $aa=$metrics->playerRows('heli_destroyed',['period'=>'all'])[0];
        self::assertSame(3.0,$aa['total']);
        self::assertSame(3,$aa['samples']);
        // Exercise all active default badges through the actual Artisan command.
        $this->artisan('estadisticas:actualizar',['--sin-restaurar'=>true])->assertExitCode(0);
        $badge=StatisticBadge::query()->where('slug','gravedad')->firstOrFail();
        self::assertSame(1,$badge->holder_id);
        self::assertSame(2.0,$badge->holder_value);
        $aaBadge=StatisticBadge::query()->where('slug','cazador-helicopteros')->firstOrFail();
        self::assertSame(1,$aaBadge->holder_id);
        self::assertSame(3.0,$aaBadge->holder_value);

        // A visibility change removes previously saved observations from every ODIN aggregate.
        self::assertCount(1,$metrics->generalRows('longest_operations',['period'=>'all']));
        $badgeService=app(BadgeService::class);
        DB::table('odin_recordings')->where('id',$record)->update(['is_hidden'=>true]);
        self::assertSame([],app(CommunityMetrics::class)->playerRows('fall',['period'=>'all']));
        self::assertSame([],app(CommunityMetrics::class)->playerRows('heli_destroyed',['period'=>'all']));
        self::assertSame([],app(CommunityMetrics::class)->generalRows('operation_duration',['period'=>'all']));
        self::assertSame([],app(CommunityMetrics::class)->generalRows('longest_operations',['period'=>'all']));
        self::assertSame([], $badgeService->ranking($badge));
        $badgeService->refresh(true);
        self::assertNull($badge->fresh()->holder_id);
        self::assertNull($badge->fresh()->holder_value);
        self::assertNull($aaBadge->fresh()->holder_id);
        self::assertSame(1,DB::table('odin_statistics_sessions')->count());
        self::assertSame(1,DB::table('odin_statistics_players')->count());
        // Unrelated web badges are not reset by hiding an ODIN recording.
        self::assertSame(1,StatisticBadge::query()->where('slug','incondicional')->firstOrFail()->holder_id);

        // No RPT exists in cache; making it visible again must reuse the saved aggregate.
        DB::table('odin_recordings')->where('id',$record)->update(['is_hidden'=>false]);
        self::assertSame(0,app(OdinStatisticsStore::class)->run(10,false)['processed']);
        $badgeService->refresh(true);
        self::assertSame(1,$badge->fresh()->holder_id);
        self::assertSame(2.0,$badge->fresh()->holder_value);
        self::assertSame(1,$aaBadge->fresh()->holder_id);
        self::assertSame(1.0,app(CommunityMetrics::class)->generalRows('operation_duration',['period'=>'all'])[0]['total']);

        // Reassigning the recording must not expose metrics for its former event.
        DB::table('events')->insert(['id'=>11,'activity_id'=>1,'event_status_id'=>1,'date'=>now()->subDays(6)]);
        DB::table('odin_recordings')->where('id',$record)->update(['operation_id'=>11]);
        self::assertSame([],app(CommunityMetrics::class)->playerRows('fall',['period'=>'all']));
        self::assertSame([],app(CommunityMetrics::class)->generalRows('longest_operations',['period'=>'all']));
    }

    public function test_eye_controls_automatic_historic_and_manual_recordings_before_extraction(): void
    {
        $this->install();
        DB::table('users')->insert(['id'=>1,'nick'=>'Jugador','promo_id'=>1]);
        DB::table('events')->insert(['id'=>10]);
        DB::table('event_slots')->insert(['id'=>1,'event_id'=>10,'user_id'=>1]);
        $service=app(OdinStatisticsStore::class);
        $rpt="ODIN START 1-2-3 world 850 combat bob1 combat3 medical2 ordnance2\n".
            "ODIN PLAYER 1-2-3 [1,1,\"Jugador\",\"Alpha\",[0,0,10],[0,1,0],[],[],[\"Consciente\"],\"\",[]]\n".
            "ODIN PLAYER 1-2-3 [3,1,\"Jugador\",\"Alpha\",[0,0,0],[0,1,0],[],[],[\"Inconsciente\"],\"\",[]]\n".
            "ODIN END 1-2-3 5 end\n";
        $create=function(array $overrides=[],array $revision=[],array $importData=[])use($rpt){
            $record=(string)Str::uuid();$rev=(string)Str::uuid();$import=(string)Str::uuid();
            DB::table('odin_imports')->insert($importData+['id'=>$import,'status'=>'lista']);
            DB::table('odin_recordings')->insert($overrides+[
                'id'=>$record,'server_id'=>'legacy','current_revision_id'=>$rev,'operation_id'=>10,
                'launch_id'=>null,'policy_blocked'=>false,'is_hidden'=>false,
            ]);
            DB::table('odin_revisions')->insert($revision+[
                'id'=>$rev,'recording_id'=>$record,'import_id'=>$import,'player_samples'=>2,
                'started_at'=>'2026-12-15 20:00:00','duration_seconds'=>5,'closed'=>true,'status'=>'ready',
            ]);
            Storage::disk('odin')->put(OdinCatalog::revisionPath($rev),$rpt);
            return [$record,$rev];
        };
        [$historic,$historicRev]=$create();
        [$manual,$manualRev]=$create(['uploaded_by'=>1],[],['uploaded_by'=>1]);
        [$hidden,$hiddenRev]=$create(['is_hidden'=>true]);
        $create(['policy_blocked'=>true]);
        $create(['operation_id'=>null]);
        $create([],['status'=>'review']);
        $create([],['player_samples'=>0]);
        $create([],[],['status'=>'error']);

        self::assertEqualsCanonicalizing([$historic,$manual],$service->candidates()->pluck('recording_id')->all());
        self::assertTrue($service->blocksEviction($historicRev));
        self::assertTrue($service->blocksEviction($manualRev));
        self::assertFalse($service->blocksEviction($hiddenRev));
        self::assertSame(['processed'=>2,'requested'=>0,'failed'=>0],$service->run(10,false));
        self::assertEqualsCanonicalizing([$historic,$manual],DB::table('odin_statistics_sessions')->pluck('recording_id')->all());
        self::assertSame(2,DB::table('odin_statistics_players')->where('user_id',1)->count());

        DB::table('odin_recordings')->where('id',$hidden)->update(['is_hidden'=>false]);
        self::assertTrue($service->blocksEviction($hiddenRev));
        self::assertSame(1,$service->run(10,false)['processed']);
        self::assertSame(3,DB::table('odin_statistics_sessions')->count());
        self::assertSame(0,$service->run(10,false)['processed']);
    }

    public function test_instructor_badge_counts_distinct_current_instructor_slots_in_any_activity_type(): void
    {
        $this->install();
        DB::table('users')->insert([
            ['id'=>1,'nick'=>'Instructor principal','promo_id'=>1,'deleted_at'=>null],
            ['id'=>2,'nick'=>'Segundo instructor','promo_id'=>1,'deleted_at'=>null],
            ['id'=>3,'nick'=>'Editor y alumno','promo_id'=>1,'deleted_at'=>null],
            ['id'=>4,'nick'=>'Instructor retirado del slot','promo_id'=>1,'deleted_at'=>null],
            ['id'=>5,'nick'=>'Cuenta borrada','promo_id'=>1,'deleted_at'=>now()],
            ['id'=>6,'nick'=>'Usuario sin promoción','promo_id'=>null,'deleted_at'=>null],
        ]);
        DB::table('platforms')->insert(['id'=>1,'name'=>'Arma 3']);
        DB::table('activity_types')->insert([
            ['id'=>1,'name'=>'CURSO','oficial'=>true],
            ['id'=>2,'name'=>'OPERACION','oficial'=>true],
        ]);
        DB::table('event_status')->insert([
            ['id'=>1,'name'=>'FINALIZADO'],
            ['id'=>2,'name'=>'CANCELADO'],
            ['id'=>3,'name'=>'ACTIVO'],
        ]);
        DB::table('slot_types')->insert([
            ['id'=>12,'name'=>' Instructor '],
            ['id'=>99,'name'=>'Alumno'],
        ]);
        DB::table('activities')->insert([
            ['id'=>1,'editor_id'=>null,'platform_id'=>1,'activity_type_id'=>1,'name'=>'Curso histórico'],
            ['id'=>2,'editor_id'=>3,'platform_id'=>1,'activity_type_id'=>1,'name'=>'Otro curso'],
            ['id'=>3,'editor_id'=>3,'platform_id'=>1,'activity_type_id'=>2,'name'=>'Operativo'],
        ]);
        $past=now()->subDays(30)->format('Y-m-d H:i:s');
        DB::table('events')->insert([
            ['id'=>10,'activity_id'=>1,'event_status_id'=>1,'date'=>$past,'deleted_at'=>null],
            ['id'=>11,'activity_id'=>1,'event_status_id'=>1,'date'=>$past,'deleted_at'=>null],
            ['id'=>12,'activity_id'=>2,'event_status_id'=>1,'date'=>$past,'deleted_at'=>null],
            ['id'=>13,'activity_id'=>1,'event_status_id'=>2,'date'=>$past,'deleted_at'=>null],
            ['id'=>14,'activity_id'=>1,'event_status_id'=>3,'date'=>$past,'deleted_at'=>null],
            ['id'=>15,'activity_id'=>3,'event_status_id'=>1,'date'=>$past,'deleted_at'=>null],
            ['id'=>16,'activity_id'=>1,'event_status_id'=>1,'date'=>$past,'deleted_at'=>$past],
            ['id'=>17,'activity_id'=>1,'event_status_id'=>1,'date'=>now()->addDay(),'deleted_at'=>null],
        ]);
        DB::table('event_slots')->insert([
            ['id'=>1,'event_id'=>10,'user_id'=>1,'slot_type_id'=>12],
            ['id'=>2,'event_id'=>10,'user_id'=>1,'slot_type_id'=>12], // Duplicate assignment: one course.
            ['id'=>3,'event_id'=>10,'user_id'=>2,'slot_type_id'=>12], // Second instructor: also one course.
            ['id'=>4,'event_id'=>10,'user_id'=>3,'slot_type_id'=>99],
            ['id'=>5,'event_id'=>11,'user_id'=>1,'slot_type_id'=>12], // Same activity, different event.
            ['id'=>6,'event_id'=>12,'user_id'=>3,'slot_type_id'=>99],
            ['id'=>7,'event_id'=>13,'user_id'=>2,'slot_type_id'=>12], // Cancelled course.
            ['id'=>8,'event_id'=>14,'user_id'=>2,'slot_type_id'=>12], // Active activity counts.
            ['id'=>9,'event_id'=>15,'user_id'=>2,'slot_type_id'=>12], // Operative type also counts.
            ['id'=>10,'event_id'=>16,'user_id'=>2,'slot_type_id'=>12], // Deleted event.
            ['id'=>11,'event_id'=>17,'user_id'=>2,'slot_type_id'=>12], // Future event.
            ['id'=>12,'event_id'=>10,'user_id'=>5,'slot_type_id'=>12],
            ['id'=>13,'event_id'=>10,'user_id'=>6,'slot_type_id'=>12],
        ]);
        // An older event may store the last actual assignment only in the slot history.
        // A later withdrawal or a current assignment as student must not count as instructor.
        DB::table('event_slot_history')->insert([
            ['id'=>1,'event_id'=>12,'user_id'=>1,'action'=>'assigned','to_slot_key'=>'instructor-1','to_slot_type_id'=>12,'created_at'=>$past],
            ['id'=>2,'event_id'=>12,'user_id'=>3,'action'=>'assigned','to_slot_key'=>'instructor-2','to_slot_type_id'=>12,'created_at'=>$past],
            ['id'=>3,'event_id'=>12,'user_id'=>4,'action'=>'assigned','to_slot_key'=>'instructor-3','to_slot_type_id'=>12,'created_at'=>$past],
            ['id'=>4,'event_id'=>12,'user_id'=>4,'action'=>'unassigned','to_slot_key'=>null,'to_slot_type_id'=>null,'created_at'=>$past],
        ]);

        config(['odin.enabled'=>false]);
        $metrics=app(CommunityMetrics::class);
        $rows=collect($metrics->playerRows('courses_taught',['period'=>'all']))->keyBy('id');
        self::assertCount(2,$rows);
        self::assertSame(3.0,$rows[1]['total']);
        self::assertSame(3,$rows[1]['events']);
        // Active trainings and operations also qualify when the member holds an Instructor slot.
        self::assertSame(3.0,$rows[2]['total']);
        self::assertSame(3,$rows[2]['events']);
        self::assertSame([], $metrics->playerRows('courses_taught',['period'=>'all','user'=>3]));
        self::assertSame([], $metrics->playerRows('courses_taught',['period'=>'1m','platform'=>999]));
        // Editor metrics remain independent and official operations still count by editor.
        self::assertSame(3,$metrics->playerRows('edited_missions',['period'=>'all'])[0]['id']);
        self::assertSame(1.0,$metrics->playerRows('edited_missions',['period'=>'all'])[0]['total']);

        $badge=StatisticBadge::query()->where('slug','instructor')->firstOrFail();
        $customDescription='Texto de instructor personalizado';
        $badge->update(['description'=>$customDescription]);
        $this->artisan('estadisticas:actualizar',['--sin-restaurar'=>true])->assertExitCode(0);
        self::assertSame(1,$badge->fresh()->holder_id);
        self::assertSame(3.0,$badge->fresh()->holder_value);
        self::assertSame($customDescription,$badge->fresh()->description);
        self::assertSame('courses_taught',$badge->fresh()->metric);
    }


    public function test_late_description_backfill_updates_only_known_legacy_text(): void
    {
        $this->install();
        DB::table('statistic_badges')->where('slug', 'inmortal')->update([
            'description' => 'Mayor número de operativos seguidos registrados sin inconsciencias.',
        ]);
        DB::table('statistic_badges')->where('slug', 'cazador-helicopteros')->update([
            'description' => 'Mayor número de helicópteros hostiles derribados con cohetes.',
        ]);
        DB::table('statistic_badges')->where('slug', 'veterano')->update([
            'description' => 'Mi texto personalizado para el tiempo',
        ]);

        (require database_path('migrations/2026_12_21_235000_fix_badge_descriptions.php'))->up();

        self::assertStringContainsString('operativos participados', (string) DB::table('statistic_badges')->where('slug', 'inmortal')->value('description'));
        self::assertStringContainsString('aviones y cazas', (string) DB::table('statistic_badges')->where('slug', 'cazador-helicopteros')->value('description'));
        self::assertSame('Mi texto personalizado para el tiempo', DB::table('statistic_badges')->where('slug', 'veterano')->value('description'));
    }

    public function test_heli_badge_migration_adds_existing_install_default_without_overwriting_customization(): void
    {
        $this->install();
        DB::table('statistic_badges')->where('slug','cazador-helicopteros')->delete();
        $migration=require database_path('migrations/2026_12_19_010000_add_heli_aa_statistic_badge.php');
        $migration->up();
        $badge=StatisticBadge::query()->where('slug','cazador-helicopteros')->firstOrFail();
        self::assertSame('heli_destroyed',$badge->metric);
        self::assertSame(0,$badge->min_samples);
        $badge->update(['name'=>'Cazador AA personalizado','min_samples'=>1,'is_active'=>false]);
        $migration->up();
        self::assertSame('Cazador AA personalizado',$badge->fresh()->name);
        self::assertSame(1,$badge->fresh()->min_samples);
        self::assertFalse($badge->fresh()->is_active);
        self::assertSame(20,StatisticBadge::query()->count());
    }


    public function test_previous_aa_badge_criterion_is_corrected_without_overwriting_image_name_or_other_badges(): void
    {
        $this->install();
        $badge=StatisticBadge::query()->where('slug','cazador-helicopteros')->firstOrFail();
        $badge->update(['metric'=>'heli_aa_accuracy','name'=>'Personalizado','image_path'=>'statistic-badges/heli.png','min_samples'=>3,'description'=>'Mayor precisión histórica estimada con misiles antiaéreos contra helicópteros hostiles en el simulador.']);
        DB::table('users')->insert(['id'=>1,'nick'=>'Jugador','promo_id'=>1]);
        $badge->forceFill(['holder_id'=>1,'holder_value'=>100])->saveQuietly();
        $migration=require database_path('migrations/2026_12_19_010100_correct_heli_badge_criterion.php');
        $migration->up();
        $migration->up();
        $badge->refresh();
        self::assertSame('heli_destroyed',$badge->metric);
        self::assertSame(0,$badge->min_samples);
        self::assertSame('Personalizado',$badge->name);
        self::assertSame('statistic-badges/heli.png',$badge->image_path);
        self::assertNull($badge->holder_id);
        self::assertNull($badge->holder_value);
        self::assertSame(20,StatisticBadge::query()->count());
    }
}
