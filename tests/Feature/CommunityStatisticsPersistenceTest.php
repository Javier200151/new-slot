<?php
namespace Tests\Feature;

use App\Models\StatisticBadge;
use App\Services\Statistics\OdinStatisticsStore;
use App\Services\Statistics\CommunityMetrics;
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
        DB::statement('CREATE TABLE event_slots (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, slot_type_id INTEGER)');
        DB::statement('CREATE TABLE event_slot_history (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, action TEXT, from_slot_key TEXT NULL, to_slot_key TEXT NULL, to_slot_type_id INTEGER NULL, changed_by_user_id INTEGER NULL, created_at TEXT NULL)');
        DB::statement('CREATE TABLE odin_recordings (id TEXT PRIMARY KEY, server_id TEXT, current_revision_id TEXT, operation_id INTEGER, launch_id TEXT, uploaded_by INTEGER NULL, policy_blocked INTEGER, is_hidden INTEGER)');
        DB::statement('CREATE TABLE odin_revisions (id TEXT PRIMARY KEY, import_id TEXT, started_at TEXT, duration_seconds REAL, closed INTEGER, status TEXT)');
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
        self::assertSame(18,StatisticBadge::query()->count());
        $badge=StatisticBadge::query()->where('slug','gravedad')->firstOrFail();
        $badge->update(['name'=>'Caída libre','image_path'=>'statistic-badges/mi-medalla.webp','is_active'=>false]);
        self::assertSame('Caída libre',$badge->fresh()->name);
        self::assertFalse($badge->fresh()->is_active);
        self::assertSame('fall',$badge->fresh()->metric);
        self::assertSame(18,StatisticBadge::query()->count());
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
        DB::table('odin_revisions')->insert(['id'=>$rev,'import_id'=>$import,'started_at'=>'2026-12-15 20:00:00','duration_seconds'=>5,'closed'=>true,'status'=>'ready']);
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
        Storage::disk('odin')->delete($path);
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

        $record=(string)Str::uuid();$rev=(string)Str::uuid();
        DB::table('odin_recordings')->insert(['id'=>$record,'server_id'=>'test','current_revision_id'=>$rev,'operation_id'=>10,'policy_blocked'=>false,'is_hidden'=>false]);
        DB::table('odin_statistics_sessions')->insert([
            'recording_id'=>$record,'revision_id'=>$rev,'algorithm'=>1,'event_id'=>10,'duration_seconds'=>3600,
            'closed'=>true,'coverage'=>'{}','started_at'=>now()->subDays(7),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        DB::table('odin_statistics_players')->insert([
            'recording_id'=>$record,'player_id'=>1,'user_id'=>1,
            'metrics'=>json_encode(['seconds'=>3600,'fall'=>2,'unconscious'=>2,'full_coverage'=>1],JSON_THROW_ON_ERROR),
        ]);

        // Execute the real aggregate, including platform, event, recording and user joins.
        $metrics=app(CommunityMetrics::class);
        $rows=$metrics->playerRows('fall',['period'=>'all','platform'=>1,'user'=>1]);
        self::assertCount(1,$rows);
        self::assertSame(1,$rows[0]['id']);
        self::assertSame(2.0,$rows[0]['total']);
        self::assertSame(1.0,$metrics->playerRows('hours',['period'=>'all'])[0]['total']);
        // Exercise all active default badges through the actual Artisan command.
        $this->artisan('estadisticas:actualizar',['--sin-restaurar'=>true])->assertExitCode(0);
        $badge=StatisticBadge::query()->where('slug','gravedad')->firstOrFail();
        self::assertSame(1,$badge->holder_id);
        self::assertSame(2.0,$badge->holder_value);
    }
}
