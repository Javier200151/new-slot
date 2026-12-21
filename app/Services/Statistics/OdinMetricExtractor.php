<?php
namespace App\Services\Statistics;

use InvalidArgumentException;

/** Bounded, streaming analysis of canonical ODIN V3 records. No general shooting or kill rankings. */
final class OdinMetricExtractor
{
    public const VERSION = 11;

    private static function point(mixed $v): bool
    {
        return is_array($v) && count($v)>=3 && is_numeric($v[0]) && is_numeric($v[1]) && is_numeric($v[2]);
    }
    private static function distance(array $a,array $b): float
    {
        return sqrt(($a[0]-$b[0])**2+($a[1]-$b[1])**2+($a[2]-$b[2])**2);
    }

    /** @param resource $stream */
    public function extract($stream): array
    {
        $helicopters=new OdinHelicopterAttribution;
        $antitank=new OdinAtAttribution;
        $globalTargets=new OdinGlobalTargetAttribution;
        $hasGlobalTelemetry=false;$globalSampleCount=0;
        $players=[];$contacts=[];$blasts=[];$friendly=[];$friendlyEvents=[];$pending=[];$shots=[];$cap=[];$duration=0;$closed=false;$maxTime=0;$bytes=0;
        $finish=function(float $until)use(&$pending,&$players,&$blasts,&$friendly):void{
            foreach($pending as $key=>$p){
                if($p['t']+3>$until)continue;
                $id=$p['id'];$m=&$players[$id]['metrics'];
                $bob=false;
                foreach($friendly as $f)if($f['id']===$id && $f['t']>=$p['previous'] && $f['t']<=$p['t'] && $p['t']-$f['t']<=5){$bob=true;break;}
                $expl=false;
                foreach($blasts as $b)if($b['t']>=$p['previous'] && $b['t']<=$p['t'] && $p['t']-$b['t']<=3 && self::distance($b['pos'],$p['pos'])<=10){$expl=true;break;}
                // Friendly fire and explosion can both explain the same episode.
                if($bob && isset($m['friendly_unconscious']))++$m['friendly_unconscious'];
                if($expl && isset($m['explosion']))++$m['explosion'];
                elseif(!$bob && $p['fall'] && isset($m['fall']))++$m['fall'];
                unset($m,$pending[$key]);
            }
        };
        while(($raw=fgets($stream,1048578))!==false){
            $bytes+=strlen($raw);
            if($bytes>1073741824)throw new InvalidArgumentException('ODIN: límite de análisis superado.');
            if(!str_ends_with($raw,"\n")&&!feof($stream))throw new InvalidArgumentException('ODIN: línea excesiva.');
            $line=trim($raw);
            if(preg_match('/"(ODIN .*)"$/D',$line,$wrapped))$line=str_replace('""','"',$wrapped[1]);
            if(!preg_match('/\bODIN (START|PLAYER|CONTACTS|EVENT|GLOBAL|END) [0-9]+(?:-[0-9]+)* (.*)$/D',$line,$match))continue;
            [, $kind,$payload]=$match;
            if($kind==='START'){
                foreach(['bob1','combat3','ordnance2','medical2','global1'] as $c)$cap[$c]=str_contains(' '.$payload.' ',' '.$c.' ');
                continue;
            }
            if($kind==='END'){$closed=true;$duration=max($duration,(float)strtok($payload,' '));continue;}
            try{$a=OdinPayload::decode($payload);}catch(InvalidArgumentException){continue;}
            if(!is_numeric($a[0]??null))continue;
            $t=(float)$a[0];
            if($t<0 || !is_finite($t))continue;
            $globalTargets->advance($t);
            if($kind==='GLOBAL'){
                $hasGlobalTelemetry=true;++$globalSampleCount;
                $globalTargets->sample($a);
                continue;
            }
            if(!is_numeric($a[1]??null))continue;
            $id=(int)$a[1];
            if($id<=0)continue;
            $duration=max($duration,$t);
            $helicopters->advance($t);
            $antitank->advance($t);
            if($t>$maxTime+1){
                $maxTime=$t;$finish($t);
                $blasts=array_filter($blasts,fn($b)=>$b['t']>=$t-12);
                $friendly=array_filter($friendly,fn($b)=>$b['t']>=$t-12);
                $contacts=array_filter($contacts,fn($b)=>$b['t']>=$t-6);
            }
            if($kind==='CONTACTS'){
                foreach(is_array($a[2]??null)?$a[2]:[] as $c){
                    if(is_array($c)){
                        $helicopters->contact($t,$id,$c);
                        $antitank->contact($t,$c);
                        $globalTargets->contact($t,$c);
                    }
                    if(!is_array($c)||!in_array($c[2]??null,['vehicle','emptyVehicle'],true)||($c[8]??null)!=='hostile'||!self::point($c[3]??null)||($c[4]??false)!==true)continue;
                    $contacts[$id.':'.($c[0]??'')]=['id'=>$id,'t'=>$t,'pos'=>$c[3]];
                }
                continue;
            }
            if(!isset($players[$id])){
                if(count($players)>=1024)throw new InvalidArgumentException('ODIN: demasiados jugadores.');
                // Drop references to the previous player's data before creating a new record.
                // Reusing $m here would overwrite that player's accumulated metrics.
                unset($p,$m);
                $initialMetrics=['seconds'=>0,'deaths'=>0];
                if($cap['bob1']??false)$initialMetrics+=['friendly_hits'=>0,'friendly_received'=>0,'friendly_kills'=>0,'friendly_deaths'=>0,'friendly_unconscious'=>0];
                if($cap['ordnance2']??false)$initialMetrics+=['at_launches'=>0,'at_hits'=>0,'at_resolved'=>0,'smoke'=>0,'frag'=>0,'explosion'=>0];
                $players[$id]=['names'=>[],'first'=>null,'last'=>null,'pos'=>null,'unconscious'=>null,'episode'=>null,'complete'=>true,'foot'=>false,'wounds_last'=>null,'metrics'=>$initialMetrics];
            }
            $p=&$players[$id];$m=&$p['metrics'];
            if($kind==='PLAYER'){
                if(!is_string($a[2]??null)||!self::point($a[4]??null))continue;
                $p['names'][(string)$a[2]]=true;
                $medical=$a[8]??[];
                $state=match($medical[0]??''){ 'Inconsciente'=>true,'Consciente'=>false,default=>null};
                $pos=$a[4];$foot=array_key_exists(10,$a)&&$a[10]===[];
                if(array_key_exists(10,$a))$m['walk_m']??=0;
                $dt=$p['last']===null?null:$t-$p['last'];
                if($p['first']===null)$p['first']=$t;
                if($state!==null)$m+=['unconscious'=>0,'recoveries'=>0,'unconscious_seconds'=>0,'unconscious_max_seconds'=>0,'fall'=>0];
                // ODIN's PLAYER samples may arrive 11-12 seconds apart. Restrict walking
                // to consecutive conscious, on-foot positions with bounded speed, but
                // keep the stricter 8-second window for medical and coverage metrics.
                if($dt!==null && $dt>0 && $dt<=20 && $p['pos']!==null
                    && $foot && $p['foot'] && $state===false && $p['unconscious']===false){
                    $d=self::distance($pos,$p['pos']);
                    if($d<=$dt*12)$m['walk_m']+=$d;
                }
                // Medical state transitions, unlike walking distance, must not disappear
                // merely because PLAYER samples are 11-12 seconds apart or a rescue is slow.
                if ($dt !== null && $dt > 0) {
                    if ($dt <= 8 && $p['pos'] !== null) $m['seconds'] += $dt; // Legacy diagnostic only.
                    if ($p['unconscious'] === true && $state !== null) {
                        if ($dt <= 20) $m['unconscious_seconds'] += $dt;
                        if ($p['episode'] !== null) $m['unconscious_max_seconds'] = max($m['unconscious_max_seconds'], $t - $p['episode']);
                    }
                    if ($p['unconscious'] === false && $state === true) {
                        ++$m['unconscious']; $p['episode'] = $t;
                        $drop = $p['pos'] !== null ? $p['pos'][2] - $pos[2] : 0;
                        $pending[] = ['id'=>$id,'t'=>$t,'previous'=>$p['last'],'pos'=>$pos,
                            'fall'=>$dt<=8 && $drop>=4 && $drop<=200 && $drop/$dt>=2.5];
                    } elseif ($p['unconscious'] === true && $state === false) {
                        ++$m['recoveries']; $p['episode'] = null;
                    }
                    if ($dt > 20) $p['complete'] = false;
                } elseif ($dt !== null && $dt < 0) {
                    $p['complete'] = false;
                }
                if ($state === true && $p['unconscious'] !== true && $p['episode'] === null)
                    $p['episode'] = $t;
                if(is_numeric($medical[7]??null)){
                    $w=(float)$medical[7];$m['wounds']=max($m['wounds']??0,$w);
                }
                $p['last']=$t;$p['pos']=$pos;$p['unconscious']=$state;$p['foot']=$foot;
                continue;
            }
            $type=$a[2]??'';$meta=$a[6]??null;
            if($type==='hit' && is_string($meta) && $meta!=='' && self::point($a[4]??null)){
                $globalTargets->collision($t,$id,$meta,$a[4]);
            }
            if($type==='death'){
                ++$m['deaths'];
                if(isset($m['friendly_deaths'])&&is_array($meta)&&($meta[0]??null)==='friendly')++$m['friendly_deaths'];
                $p['unconscious']=null;$p['episode']=null;
            }
            if($type==='kill'&&$meta==='friendly'&&isset($m['friendly_kills']))++$m['friendly_kills'];
            if ($type === 'blueOnBlue' && is_array($meta) && isset($m['friendly_hits'])) {
                // The ODIN event records the actual shooter, including vehicle gunners.
                // Do not assume sides (BLUFOR/Independent) imply human/not human.
                $shooter = filter_var($meta[3] ?? null, FILTER_VALIDATE_INT);
                $victim = filter_var($meta[1] ?? null, FILTER_VALIDATE_INT);
                if ($shooter !== false && $victim !== false && $shooter > 0 && $victim > 0 && $shooter !== $victim) {
                    $friendlyEvents[] = ['attacker'=>$shooter,'victim'=>$victim,'t'=>$t];
                    $friendly[] = ['id'=>$victim,'t'=>$t];
                }
            }
            if(!in_array($type,['launch','ordnance'],true)||!is_array($meta))continue;
            $category=$meta[0]??'';$shot=$meta[2]??null;$owner=(int)($meta[3]??0);
            if($type==='ordnance'&&in_array($category,['frag','he','hedp','het','heat','atRocket','atMissile','aaMissile','rocket','missile'],true)&&self::point($a[5]??null))
                $blasts[]=['t'=>$t,'pos'=>$a[5]];
            if($type==='ordnance'&&in_array($category,['atRocket','atMissile','aaMissile','rocket','missile'],true)
                && self::point($a[5]??null)&&is_string($shot)&&$shot!==''&&($owner===$id||$owner===0)&&($cap['ordnance2']??false))
                $helicopters->impact($t,$owner,$shot,$a[5]);
            if($type==='ordnance' && self::point($a[5]??null) && is_string($shot)
                && $shot!=='' && ($owner===$id || $owner===0)) {
                $globalTargets->impact($t,$id,$shot,(string)$category,(string)($a[3]??''),$a[5]);
            }
            if($owner!==$id||!is_string($shot)||$shot===''||!isset($m['at_launches']))continue;
            $key=$id.':'.$shot;
            $s=&$shots[$key];$s??=['id'=>$id,'category'=>$category,'weapon'=>(string)($a[3]??''),'delivery'=>(string)($meta[5]??''),'launch'=>false,'resolved'=>false,'hit'=>false];
            if($type==='launch')$s['launch']=true;
            // Only ground-weapon endpoints contribute to AT precision. The RPT can
            // label anti-air FIM-92F missiles as atMissile; they remain eligible for
            // helicopter attribution above, but must not inflate AT statistics.
            if($type==='ordnance'&&in_array($category,['atRocket','atMissile'],true)
                && !OdinAtAttribution::isAntiAir((string)($a[3]??''))
                && self::point($a[5]??null)){
                $antitank->impact($t,$owner,$shot,$a[5]);
            }
            unset($s);
            if(count($shots)>100000)throw new InvalidArgumentException('ODIN: demasiados incidentes para un análisis.');
        }
        unset($p,$m,$s);
        $finish(INF);
        $atResults=$antitank->finish();
        $globalResults=$globalTargets->finish();
        $creditedHelicopters=[];
        foreach($shots as $key=>$s){
            if(isset($s['victim'])){
                if(isset($players[$s['victim']]['metrics']['friendly_received']))++$players[$s['victim']]['metrics']['friendly_received'];
                continue;
            }
            if(!$s['launch']||!isset($players[$s['id']]))continue;
            $m=&$players[$s['id']]['metrics'];
            $mode=OdinGlobalTargetAttribution::mode($s['category'],$s['weapon']);
            $globalResult=$globalResults[$key]??null;
            if($mode==='at'){
                ++$m['at_launches'];
                // GLOBAL is private input for aggregate statistics: the collision
                // event, projectile identity and same-entity state corroborate a hit.
                // Contact-only estimates remain for recordings without GLOBAL.
                if(($globalResult['resolved']??false)===true){
                    ++$m['at_resolved'];
                    if($globalResult['hit']??false){
                        ++$m['at_hits'];
                        $kind=$globalResult['kind'];
                        $hitMetric=$kind==='ship'?'at_ship_hits':'at_vehicle_hits';
                        $m[$hitMetric]=($m[$hitMetric]??0)+1;
                        if($globalResult['ground_aircraft']??false)
                            $m['at_ground_aircraft_hits']=($m['at_ground_aircraft_hits']??0)+1;
                        if($globalResult['destroyed']??false){
                            $killMetric=$kind==='ship'?'at_ship_destroyed':'at_vehicle_destroyed';
                            $m[$killMetric]=($m[$killMetric]??0)+1;
                            if($globalResult['ground_aircraft']??false)
                                $m['at_ground_aircraft_destroyed']=($m['at_ground_aircraft_destroyed']??0)+1;
                        }
                    }else $m['at_misses']=($m['at_misses']??0)+1;
                }elseif(!$hasGlobalTelemetry){
                    if($atResults[$key]['resolved']??false)++$m['at_resolved'];
                    if($atResults[$key]['hit']??false)++$m['at_hits'];
                }
            }elseif($mode==='aa'){
                $m['aa_launches']=($m['aa_launches']??0)+1;
                if(($globalResult['resolved']??false)===true){
                    $m['aa_resolved']=($m['aa_resolved']??0)+1;
                    if($globalResult['hit']??false) {
                        $m['aa_hits']=($m['aa_hits']??0)+1;
                        $m['heli_hits']=($m['heli_hits']??0)+1; // Historical key now means ANY airborne aircraft.
                        if(($globalResult['kind']??'')==='plane')
                            $m['plane_hits']=($m['plane_hits']??0)+1;
                        if(($globalResult['destroyed']??false) && ($globalResult['hostile']??false)){
                            $heli=$globalResult['target'];
                            if(!isset($creditedHelicopters[$heli])) {
                                $creditedHelicopters[$heli]=true;
                                $m['heli_destroyed']=($m['heli_destroyed']??0)+1;
                                if(($globalResult['kind']??'')==='plane')
                                    $m['plane_destroyed']=($m['plane_destroyed']??0)+1;
                            }
                        }
                    }else $m['aa_misses']=($m['aa_misses']??0)+1;
                }
            }
            if($s['category']==='smoke' && ($s['delivery']==='thrown' || stripos((string)$s['weapon'],'grenade')!==false))++$m['smoke'];
            if($s['category']==='frag' && ($s['delivery']==='thrown' || stripos((string)$s['weapon'],'grenade')!==false || stripos((string)$s['weapon'],'frag')!==false))++$m['frag'];
            unset($m);
        }
        unset($p,$m,$s);
        // CONTACTS-only helicopter logic remains available for legacy recordings.
        // Never credit the same helicopter twice when GLOBAL corroborated it.
        foreach($helicopters->finish() as $helicopterId=>$match){
            if($hasGlobalTelemetry)continue; // No contacts-only fallback over complete GLOBAL recordings.
            if(isset($creditedHelicopters[$helicopterId]))continue;
            $owner=$match['owner'];
            if(!isset($players[$owner]))continue;
            foreach($match['shots'] as $key){
                $s=$shots[$key]??null;
                if(!$s||!$s['launch']||!in_array($s['category'],['atRocket','atMissile','aaMissile','rocket','missile'],true))continue;
                $players[$owner]['metrics']['heli_destroyed']=($players[$owner]['metrics']['heli_destroyed']??0)+1;
                break;
            }
        }
        // A whole burst is one episode per attacker/victim pair; new burst after >3 s.
        // Both identities must have PLAYER telemetry. The Store performs the final
        // ODIN-player -> registered-web-user matching before crediting badges.
        usort($friendlyEvents, static fn($a,$b)=>$a['t']<=>$b['t']);
        $burstLast=[];$friendlyPairs=[];
        foreach ($friendlyEvents as $incident) {
            $att=$incident['attacker'];$victim=$incident['victim'];
            if (!isset($players[$att],$players[$victim]) ||
                $players[$att]['first']===null || $players[$victim]['first']===null) continue;
            $pair=$att.':'.$victim;
            if (!isset($burstLast[$pair]) || $incident['t']-$burstLast[$pair]>3) {
                $friendlyPairs[$pair]=($friendlyPairs[$pair]??0)+1;
            }
            $burstLast[$pair]=$incident['t'];
        }
        $out=[];
        foreach($players as $id=>$p){
            if($p['first']===null)continue;
            $p['metrics']['full_coverage']=(int)($closed&&$p['complete']&&$p['first']<=15&&$duration-$p['last']<=15&&$p['unconscious']!==null);
            $out[$id]=['names'=>array_keys($p['names']),'metrics'=>$p['metrics']];
        }
        $cap['global_samples']=$globalSampleCount;
        return ['players'=>$out,'friendly_pairs'=>$friendlyPairs,'coverage'=>$cap,'closed'=>$closed,'duration'=>$duration];
    }
}
