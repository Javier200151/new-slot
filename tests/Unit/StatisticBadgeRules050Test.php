<?php

namespace Tests\Unit;

use App\Services\Statistics\BadgeWeekStreak;
use App\Services\Statistics\CommunityMetrics;
use App\Services\Statistics\EventOdinBadgeProgress;
use App\Services\Statistics\MetricCatalog;
use App\Services\Statistics\OdinMetricExtractor;
use Tests\TestCase;

final class StatisticBadgeRules050Test extends TestCase
{
    public function test_weekly_full_streak_accepts_replacement_and_ignores_unavailable_weeks(): void
    {
        $e = static fn(int $id,string $date,array $users): array => compact('id','date','users');
        $streaks=BadgeWeekStreak::calculate([
            $e(1,'2026-11-24 20:00:00',[1,2]),$e(2,'2026-11-27 22:30:00',[1,2]),
            $e(3,'2026-12-02 20:00:00',[1,2]),$e(4,'2026-12-04 22:30:00',[1]),
            $e(5,'2026-12-08 20:00:00',[1]), // no Friday: neither reset nor add
            $e(6,'2026-12-15 20:00:00',[1,2]),$e(7,'2026-12-18 22:30:00',[1]),
        ]);
        self::assertSame(3,$streaks[1]['best']);
        self::assertSame(3,$streaks[1]['current']);
        self::assertTrue($streaks[1]['active']);
        self::assertSame('2026-11-24 20:00:00',$streaks[1]['from']);
        self::assertSame('2026-12-18 22:30:00',$streaks[1]['to']);
        self::assertSame(1,$streaks[2]['best']);
        self::assertSame(0,$streaks[2]['current']);
        self::assertFalse($streaks[2]['active']);
    }

    public function test_signups_any_time_after_window_and_badge_catalogue(): void
    {
        self::assertTrue(CommunityMetrics::isLastMinuteSignup('2026-12-22 20:00:00','2026-12-23 09:00:00'));
        self::assertFalse(CommunityMetrics::isLastMinuteSignup('2026-12-22 20:00:00','2026-12-22 19:29:59'));
        self::assertSame('students_slots',collect(MetricCatalog::defaults())->first(fn($b)=>$b[0]==='aprendiz')[2]);
        self::assertSame('no_unconscious_streak',collect(MetricCatalog::defaults())->first(fn($b)=>$b[0]==='inmortal')[2]);
        self::assertSame('frag',collect(MetricCatalog::defaults())->first(fn($b)=>$b[0]==='brazo-beisbolista')[2]);
        self::assertSame('01:15:30',EventOdinBadgeProgress::durationLabel(4530));
    }

    private static function extract(array $rows): array
    {
        $f=fopen('php://temp','w+b');
        fwrite($f,"ODIN START 1-2-3 mapa 150 combat odin2 bob1 ordnance2 medical2\n");
        foreach ($rows as [$kind,$row]) fwrite($f,"ODIN $kind 1-2-3 ".json_encode($row,JSON_THROW_ON_ERROR)."\n");
        fwrite($f,"ODIN END 1-2-3 100 end\n");rewind($f);
        try{return (new OdinMetricExtractor())->extract($f);}finally{fclose($f);}
    }
    private static function player(float $t,int $id,string $state): array
    {
        return [$t,$id,'Jugador'.$id,'Alpha',[0,0,0],[0,1,0],[],[],[$state,-1,[],[],[],[]],'',[]];
    }
    public function test_friendly_fire_counts_one_burst_and_identifies_human_pairs_regardless_of_side(): void
    {
        $shot=static fn(float $t,int $att,int $victim): array=>
            ['EVENT',[$t,$att,'blueOnBlue','Fuego humano',[0,0,0],[],['Jugador'.$victim,(string)$victim,'Jugador'.$att,$att]]];
        $r=self::extract([
            ['PLAYER',self::player(1,1,'Consciente')],['PLAYER',self::player(1,2,'Consciente')],
            $shot(2,2,1),$shot(2.1,2,1),$shot(3,2,1), // one burst
            $shot(7,2,1), // gap >3: second burst
            $shot(8,3,1), // no PLAYER for shooter3, must be discarded
            ['PLAYER',self::player(9,1,'Consciente')],['PLAYER',self::player(9,2,'Consciente')],
        ]);
        self::assertSame(['2:1'=>2],$r['friendly_pairs']);
    }
    public function test_fragmentation_explosion_ten_metres_three_seconds_and_late_recovery(): void
    {
        $blast=static fn(float $t,array $pos): array=>['EVENT',[$t,1,'ordnance','L109A1 Frag',[0,0,0],$pos,['frag','white','id1',1,[],'thrown',[],false,false]]];
        $r=self::extract([
            ['PLAYER',self::player(1,1,'Consciente')],
            $blast(2,[9,0,0]),['PLAYER',self::player(4,1,'Inconsciente')],
            ['PLAYER',self::player(55,1,'Consciente')], // no time limit for rescue
            $blast(60,[11,0,0]),['PLAYER',self::player(62,1,'Inconsciente')],
            ['PLAYER',self::player(68,1,'Consciente')],
        ]);
        $m=$r['players'][1]['metrics'];
        self::assertSame(2,$m['unconscious']);
        self::assertSame(2,$m['recoveries']);
        self::assertSame(1,$m['explosion']);
    }
}
