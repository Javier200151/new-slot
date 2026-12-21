<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Models\User;
use App\Services\Statistics\EventOdinBadgeProgress;
use App\Services\Statistics\OdinMetricExtractor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class EventOdinBadgeProgressTest extends TestCase
{
    private function install(): array
    {
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY, nick TEXT, deleted_at TEXT NULL, status_id INTEGER NULL, promo_id INTEGER NULL)');
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, platform_id INTEGER NULL, activity_type_id INTEGER NULL, map_id INTEGER NULL, campaign_id INTEGER NULL, deleted_at TEXT NULL)');
        DB::statement('CREATE TABLE event_slots (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, slot_type_id INTEGER)');
        DB::statement('CREATE TABLE event_slot_history (id INTEGER PRIMARY KEY, event_id INTEGER, user_id INTEGER, action TEXT, from_slot_key TEXT NULL, to_slot_key TEXT NULL, to_slot_type_id INTEGER NULL, created_at TEXT NULL)');
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, event_status_id INTEGER, date TEXT, deleted_at TEXT NULL)');
        DB::statement('CREATE TABLE odin_recordings (id TEXT PRIMARY KEY, operation_id INTEGER, current_revision_id TEXT, is_hidden INTEGER, policy_blocked INTEGER)');
        DB::statement('CREATE TABLE odin_revisions (id TEXT PRIMARY KEY, recording_id TEXT, import_id TEXT, status TEXT, player_samples INTEGER)');
        DB::statement('CREATE TABLE odin_imports (id TEXT PRIMARY KEY, status TEXT)');
        (require database_path('migrations/2026_12_18_230000_create_statistics_badges_and_odin_metrics.php'))->up();
        (require database_path('migrations/2026_12_19_230000_add_filters_to_statistic_badges.php'))->up();
        config(['odin.enabled' => true]);
        DB::table('activities')->insert(['id'=>5,'platform_id'=>3,'activity_type_id'=>2,'map_id'=>8]);
        DB::table('events')->insert(['id'=>7,'activity_id'=>5,'event_status_id'=>1,'date'=>now()]); // Active, not finalized.
        for ($i=1; $i<=5; ++$i) {
            DB::table('users')->insert(['id'=>$i,'nick'=>'Jugador '.$i,'status_id'=>1]);
        }
        $id=(string) Str::uuid();$rev=(string) Str::uuid();$imp=(string) Str::uuid();
        DB::table('odin_imports')->insert(['id'=>$imp,'status'=>'lista']);
        DB::table('odin_recordings')->insert(['id'=>$id,'operation_id'=>7,'current_revision_id'=>$rev,'is_hidden'=>false,'policy_blocked'=>false]);
        DB::table('odin_revisions')->insert(['id'=>$rev,'recording_id'=>$id,'import_id'=>$imp,'status'=>'ready','player_samples'=>5]);
        DB::table('odin_statistics_sessions')->insert([
            'recording_id'=>$id,'revision_id'=>$rev,'algorithm'=>OdinMetricExtractor::VERSION,'event_id'=>7,
            'duration_seconds'=>600,'closed'=>true,'coverage'=>'{}','started_at'=>now(),
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        foreach ([1=>3,2=>2,3=>1,4=>0] as $i=>$fall) {
            DB::table('odin_statistics_players')->insert([
                'recording_id'=>$id,'player_id'=>$i,'user_id'=>$i,
                'metrics'=>json_encode(['fall'=>$fall,'unconscious'=>$fall,'recoveries'=>$fall,
                    'at_launches'=>4,'at_hits'=>$i===1?3:0,'at_resolved'=>4,'full_coverage'=>1]),
            ]);
        }
        return [$id,$rev];
    }

    private function badge(array $groups, string $slug): ?array
    {
        return collect($groups)->first(fn (array $group): bool => $group['badge']->slug === $slug);
    }

    public function test_active_event_shows_top_three_and_personal_zero_only_to_identified_participant(): void
    {
        $this->install();
        $event=Event::query()->with('activity')->findOrFail(7);
        $viewer=User::query()->findOrFail(4);
        $groups=app(EventOdinBadgeProgress::class)->forEvent($event,$viewer);
        $fall=$this->badge($groups,'gravedad');
        self::assertNotNull($fall);
        self::assertSame([1,2,3],array_column($fall['top'],'id'));
        self::assertSame([3.0,2.0,1.0],array_column($fall['top'],'value'));
        self::assertSame(4,$fall['self']['id']);
        self::assertSame(0.0,$fall['self']['value']);
        self::assertSame('Sin registros de esta métrica',EventOdinBadgeProgress::detail('fall',[]));
        self::assertNull($this->badge(app(EventOdinBadgeProgress::class)->forEvent($event,User::find(5)),'gravedad')['self']);
        self::assertNull($this->badge(app(EventOdinBadgeProgress::class)->forEvent($event,User::find(1)),'gravedad')['self']);
        self::assertNull($this->badge(app(EventOdinBadgeProgress::class)->forEvent($event,null),'gravedad')['self']);
    }

    public function test_only_current_public_authorized_revisions_contribute(): void
    {
        [$record,$revision]=$this->install();
        $event=Event::query()->with('activity')->findOrFail(7);
        $service=app(EventOdinBadgeProgress::class);
        self::assertNotEmpty($service->forEvent($event,null));
        DB::table('odin_recordings')->where('id',$record)->update(['is_hidden'=>true]);
        self::assertSame([],$service->forEvent($event,null));
        DB::table('odin_recordings')->where('id',$record)->update(['is_hidden'=>false, 'policy_blocked'=>true]);
        self::assertSame([],$service->forEvent($event,null));
        DB::table('odin_recordings')->where('id',$record)->update(['policy_blocked'=>false]);
        DB::table('odin_statistics_sessions')->where('recording_id',$record)->update(['algorithm'=>1]);
        self::assertSame([],$service->forEvent($event,null));
        DB::table('odin_statistics_sessions')->where('recording_id',$record)->update(['algorithm'=>OdinMetricExtractor::VERSION]);
        DB::table('odin_recordings')->where('id',$record)->update(['current_revision_id'=>Str::uuid()]);
        self::assertSame([],$service->forEvent($event,null));
    }

    public function test_badge_filters_and_weighted_accuracy_are_applied_to_event_contributions(): void
    {
        $this->install();
        $event=Event::query()->with('activity')->findOrFail(7);
        $service=app(EventOdinBadgeProgress::class);
        $at=collect($service->forEvent($event,User::find(4)))
            ->first(fn ($g)=>$g['badge']->metric==='at_accuracy');
        self::assertNotNull($at);
        self::assertSame(75.0,$at['top'][0]['value']);
        self::assertSame(0.0,$at['self']['value']);
        DB::table('statistic_badges')->where('metric','fall')->update(['filter_map'=>999]);
        self::assertNull($this->badge($service->forEvent($event,null),'gravedad'));
        DB::table('statistic_badges')->where('metric','fall')->update(['filter_map'=>8]);
        self::assertNotNull($this->badge($service->forEvent($event,null),'gravedad'));
        DB::table('statistic_badges')->where('metric','fall')->update(['show_public'=>false]);
        self::assertNull($this->badge($service->forEvent($event,null),'gravedad'));
        self::assertSame(75.0, EventOdinBadgeProgress::metricValue('at_accuracy', ['at_resolved'=>8,'at_hits'=>6],2,true));
        self::assertNull(EventOdinBadgeProgress::metricValue('at_accuracy', ['at_resolved'=>0,'at_hits'=>0],1,true));
        self::assertNull(EventOdinBadgeProgress::metricValue('no_unconscious',['unconscious'=>0],1,false));
    }
    public function test_historical_average_is_not_displayed_in_single_event(): void
    {
        $this->install();
        $groups = app(EventOdinBadgeProgress::class)->forEvent(Event::with('activity')->findOrFail(7), null);
        self::assertFalse(collect($groups)->contains(fn ($g) => $g['badge']->metric === 'unconscious_avg'));
    }

    public function test_replay_moments_use_pre_roll_and_do_not_expose_raw_details(): void
    {
        $moments = EventOdinBadgeProgress::moments('heli_destroyed', [[
            'recording' => 'recording-id', 'duration' => 600,
            'stored' => ['items' => ['heli_destroyed' => [
                ['t' => 5, 'detail' => 'private'], ['t' => 80], ['t' => 601],
            ]]],
        ]]);
        self::assertCount(2, $moments);
        self::assertSame('00:01:20', $moments[1]['time']);
        self::assertSame(0, $moments[0]['start']);
        self::assertSame(70.0, $moments[1]['start']);
        self::assertArrayNotHasKey('detail', $moments[0]);
    }

    public function test_odin_controls_and_statistic_badges_share_the_new_navigation_group(): void
    {
        self::assertSame('ODIN y estadísticas', \App\Filament\Pages\OdinControl::getNavigationGroup());
        self::assertSame('ODIN y estadísticas', \App\Filament\Pages\OdinSynchronization::getNavigationGroup());
        self::assertSame('ODIN y estadísticas', \App\Filament\Resources\StatisticBadges\StatisticBadgeResource::getNavigationGroup());
    }

    public function test_per_event_statistics_blade_is_placed_before_multimedia(): void
    {
        $template = file_get_contents(resource_path('views/events/show.blade.php'));
        self::assertIsString($template);
        $stats = strpos($template, "@include('events.partials.odin-badges')");
        $media = strpos($template, 'id="multimedia"');
        self::assertNotFalse($stats);
        self::assertNotFalse($media);
        self::assertLessThan($media, $stats);
    }

    public function test_leon_credits_full_duration_to_orbat_member_without_player_telemetry(): void
    {
        $this->install();
        DB::table('users')->where('id',5)->update(['promo_id'=>1]);
        DB::table('event_slots')->insert(['id'=>1,'event_id'=>7,'user_id'=>5,'slot_type_id'=>1]);
        $event=Event::query()->with('activity')->findOrFail(7);
        $groups=app(EventOdinBadgeProgress::class)->forEvent($event,User::find(5));
        $leon=collect($groups)->first(fn ($group)=>$group['badge']->metric==='hours');
        self::assertNotNull($leon);
        self::assertSame('00:10:00',$leon['common_duration']);
        self::assertSame(['Jugador 5'],$leon['members']);
        self::assertSame([],$leon['top']);
        self::assertNull($leon['self']);
        DB::table('event_slots')->where('id',1)->delete();
        $groups=app(EventOdinBadgeProgress::class)->forEvent($event,User::find(5));
        self::assertNull(collect($groups)->first(fn ($group)=>$group['badge']->metric==='hours'));
    }

}
