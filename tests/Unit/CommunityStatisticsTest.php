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

    public function test_walking_uses_realistic_telemetry_intervals_without_extending_medical_windows(): void
    {
        $r=$this->extract([
            ['PLAYER',$this->sample(1,1,'Consciente',[0,0,0])],
            ['PLAYER',$this->sample(12,1,'Consciente',[55,0,0])],    // 11 s, +55 m
            ['PLAYER',$this->sample(24,1,'Consciente',[115,0,0])],   // 12 s, +60 m
            ['PLAYER',$this->sample(45,1,'Consciente',[150,0,0])],   // 21 s: excluded
            ['PLAYER',$this->sample(57,1,'Consciente',[156,0,0])],   // 12 s, +6 m
        ]);
        $m=$r['players'][1]['metrics'];
        self::assertSame(121.0,$m['walk_m']);
        self::assertSame(0,$m['seconds']); // Previous medical/time thresholds unchanged.
    }

    public function test_new_players_do_not_reset_another_players_walk_or_other_metrics(): void
    {
        $r=$this->extract([
            ['PLAYER',$this->sample(1,1,'Consciente',[0,0,0])],
            ['PLAYER',$this->sample(6,1,'Consciente',[30,0,0])],
            ['PLAYER',$this->sample(7,2,'Consciente',[0,0,0])],
            ['PLAYER',$this->sample(9,1,'Consciente',[40,0,0])],
            ['EVENT',[10,1,'death','muerte',[40,0,0],[],['unknown','',0]]],
            ['PLAYER',$this->sample(13,2,'Consciente',[20,0,0])],
        ]);
        self::assertSame(40.0,$r['players'][1]['metrics']['walk_m']);
        self::assertSame(1,$r['players'][1]['metrics']['deaths']);
        self::assertSame(20.0,$r['players'][2]['metrics']['walk_m']);
        self::assertSame(0,$r['players'][2]['metrics']['deaths']);
    }

    public function test_walking_rejects_vehicle_transitions_excessive_speed_and_unconscious_movement(): void
    {
        $vehicle=$this->sample(36,1,'Consciente',[600,0,0]);
        $vehicle[10]=['vehiculo'];
        $r=$this->extract([
            ['PLAYER',$this->sample(1,1,'Consciente',[0,0,0])],
            ['PLAYER',$this->sample(12,1,'Consciente',[300,0,0])],  // 27 m/s: rejected
            ['PLAYER',$this->sample(24,1,'Consciente',[360,0,0])],  // +60 m
            ['PLAYER',$vehicle],                                   // travelling in vehicle
            ['PLAYER',$this->sample(48,1,'Consciente',[610,0,0])],  // first on-foot sample
            ['PLAYER',$this->sample(60,1,'Consciente',[670,0,0])],  // +60 m
            ['PLAYER',$this->sample(72,1,'Inconsciente',[680,0,0])],
            ['PLAYER',$this->sample(84,1,'Consciente',[690,0,0])],
            ['PLAYER',$this->sample(96,1,'Consciente',[700,0,0])],  // +10 m
        ]);
        self::assertSame(130.0,$r['players'][1]['metrics']['walk_m']);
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

    public function test_moving_hostile_helicopter_is_attributed_with_bounded_motion_prediction(): void
    {
        // Reproduces the timing and coordinates of a real FIM-92F vs Z-10 event:
        // the missile lands between snapshots of a fast-moving helicopter.
        $contact=fn($pos,$alive=true)=>['z10','Flex_CUP_PLA_Z10',$alive?'vehicle':'emptyVehicle',
            $pos,$alive,true,'Helicopter','Z10','hostile'];
        $launch=['EVENT',[12112.9,2,'launch','FIM-92F',[5052.17,2421.61,27.9133],
            [5052.17,2421.61,27.9133],['atMissile','white','17-34',2,[],'launcher',[],false,false]]];
        $impact=fn($pos)=>['EVENT',[12114.7,2,'ordnance','FIM-92F',[5052.17,2421.61,27.9133],
            $pos,['atMissile','white','17-34',2,[],'launcher',[],false,false]]];
        $prefix=[
            ['PLAYER',$this->sample(12110,2,'Consciente')],
            ['CONTACTS',[12110.2,1,[$contact([5585.4,2350.9,78.8671])]]],
            ['CONTACTS',[12110.7,2,[$contact([5568.39,2359.83,77.9745])]]],
            ['CONTACTS',[12111.6,10,[$contact([5544.33,2371.42,76.537])]]],
            $launch,
        ];
        $suffix=[
            // Three hostile kill events are not three destroyed helicopters.
            ['EVENT',[12114.7,2,'kill','Enemigo eliminado',[],[],'hostile']],
            ['EVENT',[12114.7,2,'kill','Enemigo eliminado',[],[],'hostile']],
            ['EVENT',[12114.7,2,'kill','Enemigo eliminado',[],[],'hostile']],
            ['CONTACTS',[12116.6,33,[$contact([5366.99,2441.38,44.7493],false)]]],
            ['PLAYER',$this->sample(12120,2,'Consciente')],
        ];
        $match=$this->extract([...$prefix,$impact([5449.32,2407.95,72.2728]),...$suffix]);
        self::assertSame(1,$match['players'][2]['metrics']['heli_destroyed']);

        // The motion model must not expand the hit radius to unrelated detonations.
        $miss=$this->extract([...$prefix,$impact([5649.32,2407.95,72.2728]),...$suffix]);
        self::assertArrayNotHasKey('heli_destroyed',$miss['players'][2]['metrics']);

        // A competing missile on the projected path makes attribution ambiguous.
        $otherLaunch=['EVENT',[12113,3,'launch','misil',[5000,2400,25],[5000,2400,25],
            ['aaMissile','white','other-1',3,[],'launcher',[],false,false]]];
        $otherImpact=['EVENT',[12114.8,3,'ordnance','misil',[5000,2400,25],[5451,2409,72],
            ['aaMissile','white','other-1',3,[],'launcher',[],false,false]]];
        $ambiguous=$this->extract([['PLAYER',$this->sample(12110,3,'Consciente')],
            ...$prefix,$otherLaunch,$impact([5449.32,2407.95,72.2728]),$otherImpact,...$suffix]);
        self::assertArrayNotHasKey('heli_destroyed',$ambiguous['players'][2]['metrics']);
        self::assertArrayNotHasKey('heli_destroyed',$ambiguous['players'][3]['metrics']);
    }

    public function test_second_pacific_shield_z8l_uses_recent_owner_sighting_and_correlated_nearby_observer(): void
    {
        // Real ODIN Z-8L incident at 02:43:32 (FIM-92F, projectile 17-12).
        // Reyero last sees the SAME hostile helicopter 5.55 s before the impact,
        // while a teammate sees it within 12 m shortly before destruction.
        $contact=fn($pos,$alive=true,$relation='hostile')=>
            ['2:12681','Flex_CUP_PLA_Z8L',$alive?'vehicle':'emptyVehicle',
                $pos,$alive,$relation==='hostile','Helicopter','Z8L',$relation];
        $base=[
            ['PLAYER',$this->sample(9806,2,'Consciente')],
            ['CONTACTS',[9807.25,2,[$contact([4681.94,3071.19,193.982])]]],
            ['EVENT',[9810.9,2,'launch','FIM-92F',[5063.98,2891.06,14.6261],
                [5063.98,2891.06,14.6261],['atMissile','white','17-12',2,[],'launcher',[],false,false]]],
            ['CONTACTS',[9811.92,27,[$contact([4924.24,3177.61,153.524])]]],
            ['EVENT',[9812.8,2,'ordnance','FIM-92F',[5063.98,2891.06,14.6261],
                [4934.38,3182.81,155.01],['atMissile','white','17-12',2,[],'launcher',[],false,false]]],
            ['EVENT',[9812.8,2,'kill','Enemigo eliminado',[],[],'hostile']],
            ['EVENT',[9812.8,2,'kill','Enemigo eliminado',[],[],'hostile']],
            ['EVENT',[9812.8,2,'kill','Enemigo eliminado',[],[],'hostile']],
            ['CONTACTS',[9812.86,30,[$contact([4974.94,3203.9,145.223],false)]]],
            ['CONTACTS',[9814.08,34,[$contact([5041.9,3239.13,126.098],false)]]],
            ['PLAYER',$this->sample(9818,2,'Consciente')],
        ];
        $r=$this->extract($base);
        self::assertSame(1,$r['players'][2]['metrics']['heli_destroyed']);

        // A competing near-impact missile prevents attribution to either user.
        $contested=$base;
        array_splice($contested,3,0,[
            ['PLAYER',$this->sample(9810.8,3,'Consciente')],
            ['EVENT',[9810.95,3,'launch','FIM-92F',[5000,2800,14],[5000,2800,14],
                ['aaMissile','white','other-z8',3,[],'launcher',[],false,false]]],
        ]);
        array_splice($contested,10,0,[
            ['EVENT',[9812.81,3,'ordnance','FIM-92F',[5000,2800,14],
                [4935,3183,155],['aaMissile','white','other-z8',3,[],'launcher',[],false,false]]],
        ]);
        $conflict=$this->extract($contested);
        self::assertArrayNotHasKey('heli_destroyed',$conflict['players'][2]['metrics']);
        self::assertArrayNotHasKey('heli_destroyed',$conflict['players'][3]['metrics']);
    }

    public function test_nearby_team_sighting_alone_does_not_assign_a_helicopter_kill(): void
    {
        $contact=fn($pos,$alive=true,$relation='hostile')=>
            ['z8-safe','demo',$alive?'vehicle':'emptyVehicle',$pos,$alive,
                $relation==='hostile','Helicopter','',$relation];
        $records=[
            ['PLAYER',$this->sample(1,2,'Consciente')],
            ['EVENT',[3,2,'launch','misil',[0,0,0],[0,0,0],
                ['aaMissile','white','unverified',2,[],'launcher',[],false,false]]],
            ['CONTACTS',[4,27,[$contact([100,0,50])]]],
            ['EVENT',[5,2,'ordnance','misil',[0,0,0],[100,0,50],
                ['aaMissile','white','unverified',2,[],'launcher',[],false,false]]],
            ['CONTACTS',[6,27,[$contact([100,0,50],false)]]],
            ['PLAYER',$this->sample(9,2,'Consciente')],
        ];
        $r=$this->extract($records);
        self::assertArrayNotHasKey('heli_destroyed',$r['players'][2]['metrics']);

        // Even with the shooter's observation, a far-away impact is unrelated.
        array_splice($records,1,0,[['CONTACTS',[2,2,[$contact([80,0,50])]]]]);
        $records[4][1][5]=[300,0,50];
        $far=$this->extract($records);
        self::assertArrayNotHasKey('heli_destroyed',$far['players'][2]['metrics']);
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
