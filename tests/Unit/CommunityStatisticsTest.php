<?php
namespace Tests\Unit;

use App\Services\Statistics\BadgeService;
use App\Services\Statistics\CommunityMetrics;
use App\Services\Statistics\MetricCatalog;
use App\Services\Statistics\OdinMetricExtractor;
use PHPUnit\Framework\TestCase;

class CommunityStatisticsTest extends TestCase
{
    public function test_streak_uses_only_completed_calendar_entries_and_breaks_on_missing_day(): void
    {
        self::assertTrue(CommunityMetrics::isStreakDay('2026-12-15 20:00:00'));
        self::assertTrue(CommunityMetrics::isStreakDay('2026-12-18 22:30:00'));
        self::assertFalse(CommunityMetrics::isStreakDay('2026-12-17 20:00:00'));
        $r=CommunityMetrics::streaks(['2026-12-01'=>[1,2], '2026-12-04'=>[1,1,2], '2026-12-08'=>[2], '2026-12-18'=>[1,2]]);
        self::assertSame(['current'=>1,'best'=>2],$r[1]);
        self::assertSame(['current'=>4,'best'=>4],$r[2]);
    }

    public function test_dynamic_badge_holder_keeps_tie_and_loses_on_strictly_better_score(): void
    {
        $rows=[['id'=>1,'total'=>90,'events'=>1,'samples'=>1],['id'=>2,'total'=>80,'events'=>20,'samples'=>20],['id'=>3,'total'=>80,'events'=>21,'samples'=>21]];
        self::assertSame(3,BadgeService::choose($rows,'desc',3,10,20)[0]['id']);
        $rows[1]['total']=81;
        self::assertSame(2,BadgeService::choose($rows,'desc',3,10,20)[0]['id']);
        self::assertSame(3,BadgeService::choose($rows,'asc',3,10,20)[0]['id']);
        self::assertCount(18,MetricCatalog::defaults());
        self::assertArrayNotHasKey('kills',MetricCatalog::PLAYER);
    }

    private function extract(array $records): array
    {
        $stream=fopen('php://temp','w+b');
        fwrite($stream,"ODIN START 1-2-3 world 850 combat odin2 bob1 combat3 medical2 ordnance2 vehicle1\n");
        foreach($records as [$kind,$row])fwrite($stream,"ODIN $kind 1-2-3 ".json_encode($row,JSON_THROW_ON_ERROR)."\n");
        fwrite($stream,"ODIN END 1-2-3 15 end\n");rewind($stream);
        try{return (new OdinMetricExtractor)->extract($stream);}finally{fclose($stream);}
    }

    private function sample(float $time,int $id,string $state,array $position=[0,0,0]): array
    {
        return [$time,$id,'Jugador'.$id,'Alpha',$position,[0,1,0],[],[],[$state,-1,[],[],[],[]],'',[]];
    }

    public function test_unconsciousness_is_a_transition_not_a_sample_and_explosion_is_estimated(): void
    {
        $r=$this->extract([
            ['PLAYER',$this->sample(1,1,'Consciente')],
            ['EVENT',[2,1,'ordnance','granada',[0,0,0],[1,1,0],['frag','white','s-1',1,[],'thrown',[],false,false]]],
            ['PLAYER',$this->sample(3,1,'Inconsciente')],
            ['PLAYER',$this->sample(5,1,'Inconsciente')],
            ['PLAYER',$this->sample(7,1,'Consciente')],
            ['PLAYER',$this->sample(9,1,'Consciente')],
            ['EVENT',[10,1,'death','Muerte del jugador',[0,0,0],[],['unknown','',0]]],
        ]);
        $m=$r['players'][1]['metrics'];
        self::assertSame(1,$m['unconscious']);
        self::assertSame(1,$m['recoveries']);
        self::assertSame(1,$m['explosion']);
        self::assertSame(1,$m['deaths']);
        self::assertSame(0,$m['full_coverage']);
    }

    public function test_fall_and_at_require_spatial_evidence_and_deduplicate_launch(): void
    {
        $r=$this->extract([
            ['PLAYER',$this->sample(1,1,'Consciente',[0,0,10])],
            ['PLAYER',$this->sample(3,1,'Inconsciente',[0,0,0])],
            ['PLAYER',$this->sample(5,1,'Consciente')],
            ['EVENT',[6,1,'launch','AT',[0,0,0],[0,0,0],['atRocket','white','at-1',1,[],'launcher',[],false,false]]],
            ['CONTACTS',[7,1,[['v-1','vehicle','vehicle',[50,0,0],true,true,'','', 'hostile']]]],
            ['EVENT',[8,1,'ordnance','AT',[0,0,0],[54,0,0],['atRocket','white','at-1',1,[],'launcher',[],false,false]]],
            ['EVENT',[8,1,'ordnance','AT',[0,0,0],[54,0,0],['atRocket','white','at-1',1,[],'launcher',[],false,false]]],
            ['PLAYER',$this->sample(9,1,'Consciente')],
            ['PLAYER',$this->sample(11,1,'Consciente')],
        ]);
        $m=$r['players'][1]['metrics'];
        self::assertSame(1,$m['fall']);
        self::assertSame(1,$m['at_launches']);
        self::assertSame(1,$m['at_resolved']);
        self::assertSame(1,$m['at_hits']);
    }
}
