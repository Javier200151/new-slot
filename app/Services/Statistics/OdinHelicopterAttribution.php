<?php

namespace App\Services\Statistics;

use InvalidArgumentException;

/** Match virtual ordnance endpoints to observed live -> destroyed helicopter contacts.
 * No general kill statistics and no assumptions about an unobserved disappearance.
 */
final class OdinHelicopterAttribution
{
    private const BEFORE = 5;
    // Owner observations may be slightly older than a teammate's near-impact contact.
    // An observed, uniquely identified hostile helicopter and a spatially corroborated
    // impact are still required; this is not a wider hit radius.
    private const OWNER_SIGHT = 8;
    private const AFTER = 12;
    private const REORDER = 3;
    private const DISTANCE = 15;

    private array $live=[];
    private array $dead=[];
    private array $finished=[];
    private array $impacts=[];
    private array $seenImpacts=[];
    private array $matches=[];
    private float $clock=0;
    private int $samples=0;

    private static function point(mixed $v): bool
    {
        return is_array($v) && count($v)>=3 && is_numeric($v[0]) && is_numeric($v[1]) && is_numeric($v[2]);
    }

    private static function near(array $a,array $b): bool
    {
        return ($a[0]-$b[0])**2+($a[1]-$b[1])**2+($a[2]-$b[2])**2<=self::DISTANCE**2;
    }

    /**
     * A moving helicopter can travel far between sparse CONTACTS samples.
     * Extrapolate only a short, plausible trajectory from two *pre-impact*
     * hostile observations, keeping the original 15 m 3D hit tolerance.
     */
    private static function movingNear(array $live,array $impact): bool
    {
        $latest=null;$previous=null;
        foreach($live as $sample){
            if(!$sample['hostile']||$sample['t']>$impact['t']||$impact['t']-$sample['t']>self::BEFORE)continue;
            if($latest===null||$sample['t']>$latest['t']){
                $previous=$latest;
                $latest=$sample;
            }elseif($previous===null||$sample['t']>$previous['t']){
                $previous=$sample;
            }
        }
        if($latest===null||$previous===null)return false;
        $dt=$latest['t']-$previous['t'];
        $lead=$impact['t']-$latest['t'];
        if($dt<0.3||$dt>3||$lead<0||$lead>4)return false;
        $travel=sqrt(($latest['pos'][0]-$previous['pos'][0])**2
            +($latest['pos'][1]-$previous['pos'][1])**2
            +($latest['pos'][2]-$previous['pos'][2])**2);
        // Reject stationary/noisy snapshots and implausible velocity spikes.
        if($travel/$dt<2||$travel/$dt>100)return false;
        $predicted=[];
        for($axis=0;$axis<3;++$axis)
            $predicted[$axis]=$latest['pos'][$axis]
                +($latest['pos'][$axis]-$previous['pos'][$axis])/$dt*$lead;
        return self::near($predicted,$impact['pos']);
    }

    /**
     * A helicopter may move several dozen metres between the last live CONTACT
     * and the first destroyed CONTACT. Check whether an observed projectile
     * intersects the 3D swept segment while the timestamps agree (<= 1 s).
     * This is NOT a blanket expansion of the 15 m hit radius. It uses actual
     * live/dead positions of the same unique hostile helicopter ID.
     */
    private static function sweptNear(array $live,array $dead,array $impact): bool
    {
        if($dead['t']<$impact['t'] || $dead['t']-$impact['t']>self::AFTER)return false;
        $latest=null;
        foreach($live as $sample){
            if(!$sample['hostile']||$sample['t']>$impact['t']||$impact['t']-$sample['t']>self::BEFORE)continue;
            if($latest===null||$sample['t']>$latest['t'])$latest=$sample;
        }
        if($latest===null)return false;
        $dt=$dead['t']-$latest['t'];
        if($dt<0.2||$dt>6)return false;
        $start=$latest['pos'];$end=$dead['pos'];$pos=$impact['pos'];
        $dx=$end[0]-$start[0];$dy=$end[1]-$start[1];$dz=$end[2]-$start[2];
        $length2=$dx*$dx+$dy*$dy+$dz*$dz;
        if($length2<=0 || sqrt($length2)/$dt>100)return false;
        $ratio=max(0,min(1,(($pos[0]-$start[0])*$dx+($pos[1]-$start[1])*$dy+($pos[2]-$start[2])*$dz)/$length2));
        if(abs($latest['t']+$ratio*$dt-$impact['t'])>1)return false;
        $projected=[$start[0]+$ratio*$dx,$start[1]+$ratio*$dy,$start[2]+$ratio*$dz];
        return self::near($projected,$pos);
    }

    public function advance(float $time): void
    {
        if($time<=$this->clock+1)return;
        $this->clock=$time;
        $this->resolve($time-self::REORDER);
        $old=$time-self::AFTER-self::BEFORE-self::REORDER-2;
        $this->impacts=array_filter($this->impacts,fn($i)=>$i['t']>=$old);
        foreach($this->live as $heli=>$samples){
            $before=count($samples);
            $samples=array_filter($samples,fn($s)=>$s['t']>=$old);
            $this->samples-=($before-count($samples));
            if($samples)$this->live[$heli]=$samples;
            else unset($this->live[$heli]);
        }
    }

    public function contact(float $t,int $observer,array $c): void
    {
        $heli=$c[0]??null;
        if(!is_string($heli)||$heli===''||strlen($heli)>100||isset($this->finished[$heli])
            ||!in_array($c[2]??null,['vehicle','emptyVehicle'],true)
            ||!is_string($c[6]??null)||strtolower(trim($c[6]))!=='helicopter'||!self::point($c[3]??null))return;
        if(($c[4]??null)===false){
            // Wrecks often no longer have a commander, so their relation becomes unknown.
            if(!isset($this->dead[$heli])||$t<$this->dead[$heli]['t'])
                $this->dead[$heli]=['t'=>$t,'pos'=>$c[3]];
        }elseif(($c[4]??null)===true){
            ++$this->samples;
            $this->live[$heli][]=['t'=>$t,'observer'=>$observer,'pos'=>$c[3],'hostile'=>($c[8]??null)==='hostile'&&$c[2]==='vehicle'];
        }
        if($this->samples>100000||count($this->live)>10000||count($this->live[$heli]??[])>5000||count($this->dead)+count($this->finished)>50000)
            throw new InvalidArgumentException('ODIN: demasiados contactos de helicópteros.');
    }

    public function impact(float $t,int $owner,string $shot,array $pos): void
    {
        $key=$owner.':'.$shot;
        // A later duplicate can never extend the correlation window.
        if(!isset($this->seenImpacts[$key])||$t<$this->seenImpacts[$key]){
            $this->seenImpacts[$key]=$t;
            $this->impacts[$key]=['t'=>$t,'owner'=>$owner,'key'=>$key,'pos'=>$pos];
        }
        if(count($this->seenImpacts)>100000)
            throw new InvalidArgumentException('ODIN: demasiados impactos de proyectiles.');

    }

    private function resolve(float $until): void
    {
        foreach($this->dead as $heli=>$d){
            if($d['t']>$until)continue;
            $live=$this->live[$heli]??[];
            $owners=[];
            // A later explicit live sample contradicts the destruction observation.
            foreach($live as $s)if($s['t']>$d['t']){
                $this->finished[$heli]=true;
                $this->samples-=count($live);
                unset($this->dead[$heli],$this->live[$heli]);
                continue 2;
            }
            foreach($this->impacts as $i){
                if($i['t']>$d['t']||$d['t']-$i['t']>self::AFTER)continue;
                $near=false;$hostile=false;$latest=[];
                foreach($live as $s){
                    if($s['t']>$i['t']||$i['t']-$s['t']>self::BEFORE)continue;
                    $observer=$s['observer'];
                    if(!isset($latest[$observer])||$s['t']>=$latest[$observer]['t'])$latest[$observer]=$s;
                }
                // Keep the original static check; predict only fast-moving contacts.
                $motionNear=self::movingNear($live,$i);
                $sweptNear=self::sweptNear($live,$d,$i);
                foreach($latest as $s){
                    if(!$s['hostile'])continue;
                    if(self::near($s['pos'],$i['pos'])||self::near($d['pos'],$i['pos'])||$motionNear||$sweptNear){
                        $near=true;
                        if($s['observer']===$i['owner'])$hostile=true;
                    }
                }
                // The shooter may have lost visual contact as the helicopter passed other
                // observers. Permit a recent hostile observation of the SAME contact
                // from the owner, but only when another observation already places the
                // missile impact within the original 15 m tolerance.
                if($near && !$hostile){
                    foreach($live as $s){
                        if($s['observer']===$i['owner'] && $s['hostile']
                            && $s['t']<=$i['t'] && $i['t']-$s['t']<=self::OWNER_SIGHT){
                            $hostile=true;
                            break;
                        }
                    }
                }
                // This higher-confidence geometry supports impact attribution even
                // if the launcher never personally observed the helicopter. Other
                // observers must have seen the SAME helicopter alive and hostile.
                // The extractor independently requires a real matching launch.
                if($near && $sweptNear)$hostile=true;
                // A competing projectile from another player prevents attribution,
                // even if that shooter had no own hostile sighting.
                if($near)$owners[$i['owner']][$i['key']]=$hostile;
            }
            // One observed wreck, at most one owner. Verify a registered launch
            // later in the extractor; unregistered impacts can still introduce ambiguity.
            if(count($owners)===1){
                $owner=array_key_first($owners);
                $keys=array_keys(array_filter($owners[$owner]));
                if($keys)$this->matches[$heli]=['owner'=>$owner,'shots'=>$keys];
            }
            $this->finished[$heli]=true;
            $this->samples-=count($live);
            unset($this->dead[$heli],$this->live[$heli]);
        }
    }

    /** Return one candidate attribution per previously alive, now destroyed contact. */
    public function finish(): array
    {
        $this->resolve(INF);
        return $this->matches;
    }
}
