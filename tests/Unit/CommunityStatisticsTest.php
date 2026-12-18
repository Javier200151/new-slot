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
        self::assertCount(19,MetricCatalog::defaults());
        self::assertArrayNotHasKey('kills',MetricCatalog::PLAYER);
    }

    private function extract(array $records): array
    {
        $stream=fopen('php://temp','w+b');
        fwrite($stream,"ODIN START 1-2-3 world 850 combat odin2 bob1 combat3 medical2 ordnance2 vehicle1\n");
        foreach($records as [$kind,$row])fwrite($stream,"ODIN $kind 1-2-3 ".json_encode($row,JSON_THROW_ON_ERROR)."\n");
        $duration=max(15,...array_map(fn($row)=>(float)$row[1][0],$records));
        fwrite($stream,"ODIN END 1-2-3 $duration end\n");rewind($stream);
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

    public function test_helicopter_destruction_uses_any_missile_type_and_deduplicates_wrecks(): void
    {
        $launch=fn($t,$shot,$cat,$id=1)=>['EVENT',[$t,$id,'launch','misil',[0,0,0],[0,0,0],[$cat,'white',$shot,$id,[],'rocket',[],false,false]]];
        $end=fn($t,$shot,$cat,$pos,$id=1)=>['EVENT',[$t,$id,'ordnance','misil',[0,0,0],$pos,[$cat,'white',$shot,$id,[],'rocket',[],false,false]]];
        $contact=fn($key,$pos,$alive=true,$relation='hostile',$type='Helicopter')=>[$key,'demo_class',$alive?'vehicle':'emptyVehicle',$pos,$alive,$relation==='hostile',$type,'',$relation];
        $r=$this->extract([
            ['PLAYER',$this->sample(1,1,'Consciente')],
            ['PLAYER',$this->sample(1,2,'Consciente')],
            $launch(2,'at1','atRocket'),
            ['CONTACTS',[2,1,[$contact('h1',[100,0,50])]]],
            $end(3,'at1','atRocket',[101,0,50]),
            $end(3,'at1','atRocket',[101,0,50]),
            ['CONTACTS',[4,2,[$contact('h1',[100,0,50],false,'unknown')]]],
            ['CONTACTS',[5,1,[$contact('h1',[100,0,50],false,'unknown')]]],
            $launch(6,'aa1','aaMissile'),
            ['CONTACTS',[6,1,[$contact('h2',[400,0,50])]]],
            // Destruction observation arrived before a slightly earlier effect.
            ['CONTACTS',[8,2,[$contact('h2',[400,0,50],false,'unknown')]]],
            $end(7,'aa1','aaMissile',[400,0,50]),
            $launch(9,'generic','missile'),
            ['CONTACTS',[9,1,[$contact('h3',[700,0,50])]]],
            $end(10,'generic','missile',[700,0,50]),
            ['CONTACTS',[11,1,[$contact('h3',[700,0,0],false,'unknown')]]],
            // Near hit without subsequent destruction is not a derribo.
            $launch(12,'survives','atMissile'),
            ['CONTACTS',[12,1,[$contact('survives',[1000,0,50])]]],
            $end(13,'survives','atMissile',[1000,0,50]),
            ['CONTACTS',[14,1,[$contact('survives',[1000,0,50])]]],
            ['PLAYER',$this->sample(15,1,'Consciente')],
            ['PLAYER',$this->sample(15,2,'Consciente')],
        ]);
        self::assertSame(3,$r['players'][1]['metrics']['heli_destroyed']);
        self::assertArrayNotHasKey('heli_destroyed',$r['players'][2]['metrics']);
    }

    public function test_helicopter_destruction_rejects_ambiguous_friendly_preexisting_and_unrelated_wrecks(): void
    {
        $launch=fn($t,$shot,$id=1)=>['EVENT',[$t,$id,'launch','cohete',[0,0,0],[0,0,0],['rocket','white',$shot,$id,[],'rocket',[],false,false]]];
        $end=fn($t,$shot,$pos,$id=1)=>['EVENT',[$t,$id ?: 1,'ordnance','cohete',[0,0,0],$pos,['rocket','white',$shot,$id,[],'rocket',[],false,false]]];
        $contact=fn($key,$pos,$alive=true,$relation='hostile',$type='Helicopter')=>[$key,'demo_class',$alive?'vehicle':'emptyVehicle',$pos,$alive,$relation==='hostile',$type,'',$relation];
        $r=$this->extract([
            ['PLAYER',$this->sample(1,1,'Consciente')],
            ['PLAYER',$this->sample(1,2,'Consciente')],
            $launch(2,'ambiguous1'),$launch(2,'ambiguous2',2),
            ['CONTACTS',[2,1,[$contact('ambiguous',[100,0,50])]]],
            $end(3,'ambiguous1',[100,0,50]),$end(3,'ambiguous2',[101,0,50],2),
            ['CONTACTS',[4,1,[$contact('ambiguous',[100,0,50],false,'unknown')]]],
            $launch(5,'friendly'),
            ['CONTACTS',[5,1,[$contact('friendly',[300,0,50],true,'friendly')]]],
            $end(6,'friendly',[300,0,50]),
            ['CONTACTS',[7,1,[$contact('friendly',[300,0,50],false,'unknown')]]],
            $launch(8,'existing'),
            ['CONTACTS',[8,1,[$contact('existing',[500,0,50],false,'unknown')]]],
            $end(9,'existing',[500,0,50]),
            ['CONTACTS',[10,1,[$contact('existing',[500,0,50],false,'unknown')]]],
            $launch(11,'far'),
            ['CONTACTS',[11,1,[$contact('far',[700,0,50])]]],
            $end(12,'far',[900,0,50]),
            ['CONTACTS',[13,1,[$contact('far',[700,0,50],false,'unknown')]]],
            $launch(14,'plane'),
            ['CONTACTS',[14,1,[$contact('plane',[1000,0,50],true,'hostile','Plane')]]],
            $end(15,'plane',[1000,0,50]),
            ['CONTACTS',[16,1,[$contact('plane',[1000,0,50],false,'unknown','Plane')]]],
            $launch(17,'unknown'),
            ['CONTACTS',[17,1,[$contact('unknown',[1200,0,50])]]],
            $end(18,'unknown',[1200,0,50]),$end(18,'unknown-origin',[1200,0,50],0),
            ['CONTACTS',[19,1,[$contact('unknown',[1200,0,50],false,'unknown')]]],
            // No launch record, even though impact and destruction were observed.
            ['CONTACTS',[20,1,[$contact('no-launch',[1400,0,50])]]],
            $end(21,'no-launch',[1400,0,50]),
            ['CONTACTS',[22,1,[$contact('no-launch',[1400,0,50],false,'unknown')]]],
            ['PLAYER',$this->sample(23,1,'Consciente')],
            ['PLAYER',$this->sample(23,2,'Consciente')],
        ]);
        self::assertArrayNotHasKey('heli_destroyed',$r['players'][1]['metrics']);
        self::assertArrayNotHasKey('heli_destroyed',$r['players'][2]['metrics']);
    }

    public function test_explosion_counts_only_a_new_nearby_unconscious_episode_after_blast(): void
    {
        $blast=fn($t,$point,$id=2)=>['EVENT',[$t,$id,'ordnance','explosión',[0,0,0],$point,['he','white','e'.$t,$id,[],'weapon',[],false,false]]];
        $r=$this->extract([
            ['PLAYER',$this->sample(1,1,'Consciente')],
            ['PLAYER',$this->sample(1,2,'Consciente')],
            $blast(2,[1,1,0]),
            ['PLAYER',$this->sample(3,1,'Inconsciente')],
            // Repeated samples and further blasts while unconscious cannot count again.
            $blast(4,[0,0,0]),
            ['PLAYER',$this->sample(5,1,'Inconsciente')],
            ['PLAYER',$this->sample(6,1,'Consciente')],
            ['PLAYER',$this->sample(7,1,'Inconsciente')],
            $blast(8,[0,0,0]), // too late; the new episode already began
            ['PLAYER',$this->sample(9,1,'Consciente')],
            $blast(10,[100,0,0]), // too far
            ['PLAYER',$this->sample(11,1,'Inconsciente')],
            ['PLAYER',$this->sample(12,1,'Consciente')],
            $blast(13,[2,0,0]),
            ['EVENT',[13,2,'blueOnBlue','fuego aliado',[0,0,0],[],['Jugador1','1','Jugador2',2]]],
            ['PLAYER',$this->sample(14,1,'Inconsciente')],
            ['PLAYER',$this->sample(15,1,'Consciente')],
        ]);
        self::assertSame(4,$r['players'][1]['metrics']['unconscious']);
        self::assertSame(2,$r['players'][1]['metrics']['explosion']);
        self::assertSame(1,$r['players'][1]['metrics']['friendly_unconscious']);
    }
}
