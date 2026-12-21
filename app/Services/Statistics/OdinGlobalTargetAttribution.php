<?php

namespace App\Services\Statistics;

use InvalidArgumentException;

/**
 * Corroborates projectile endpoints against ODIN GLOBAL snapshots, without exposing
 * GLOBAL locations to tactical viewers. A near endpoint is an estimated impact;
 * destruction additionally requires the SAME object's observed alive -> dead edge.
 *
 * No damage/instigator field is available in GLOBAL: these are corroborated
 * estimates, not engine-confirmed direct-hit or kill notifications.
 */
final class OdinGlobalTargetAttribution
{
    private const RADIUS = 8.0;
    private const BEFORE = 5.0;
    private const AFTER = 3.0;
    private const DEAD_BEFORE = 0.6;
    private const KEEP = 16.0;

    /** @var array<string, list<array<string,mixed>>> */
    private array $recent = [];
    /** @var array<string,array{kind:string,hostile:bool,t:float}> */
    private array $known = [];
    /** @var list<float> */
    private array $coverage = [];
    /** @var array<string,array<string,mixed>> */
    private array $pending = [];
    /** Events from the weapon telemetry, keyed by player:projectile. */
    private array $collisionSignals = [];
    /** @var array<string,array<string,mixed>> */
    private array $results = [];
    private float $clock = 0;
    private int $samples = 0;

    private static function point(mixed $value): bool
    {
        return is_array($value) && count($value) >= 3
            && is_numeric($value[0]) && is_numeric($value[1]) && is_numeric($value[2]);
    }

    private static function near(array $a, array $b): bool
    {
        return ($a[0]-$b[0]) ** 2 + ($a[1]-$b[1]) ** 2 + ($a[2]-$b[2]) ** 2 <= self::RADIUS ** 2;
    }

    /**
     * ODIN positions are ATL. A low object is grounded; high altitude or a climb with
     * meaningful speed supports being airborne. The uncertain band gets NO credit.
     * No ground-terrain model or Arma engine air-state flag exists in this RPT.
     */
    private static function airState(array $pos, mixed $velocity): string
    {
        $height = (float) $pos[2];
        if ($height <= 7.0) return 'ground';
        $speed = self::point($velocity)
            ? sqrt((float)$velocity[0] ** 2 + (float)$velocity[1] ** 2 + (float)$velocity[2] ** 2)
            : 0.0;
        if ($height >= 20.0 || ($height >= 8.0 && $speed >= 8.0)) return 'air';
        return 'unknown';
    }

    /** CONTACTS provides the real Arma vehicle superclass and hostility, when observed. */
    public function contact(float $t, array $contact): void
    {
        $id = $contact[0] ?? null;
        $type = strtolower((string) ($contact[6] ?? ''));
        if (!is_string($id) || $id === '' || strlen($id) > 100
            || !in_array($contact[2] ?? null, ['vehicle', 'emptyVehicle'], true)) return;
        $kind = match ($type) {
            'helicopter' => 'helicopter',
            'plane' => 'plane',
            'ship', 'boat' => 'ship',
            default => '',
        };
        // Ground vehicles still supply trusted friendly/hostile context.
        $hostile = ($contact[8] ?? null) === 'hostile' && ($contact[4] ?? false) === true;
        $friendly = ($contact[8] ?? null) === 'friendly';
        $prev = $this->known[$id] ?? null;
        $this->known[$id] = ['kind'=>$kind!==''?$kind:($prev['kind']??''), 'hostile'=>$hostile || ($prev['hostile'] ?? false), 'friendly'=>$friendly || ($prev['friendly'] ?? false), 't'=>$t];
    }

    /** @param array<mixed> $a A validated ODIN GLOBAL sample. */
    public function sample(array $a): void
    {
        $t = $a[0] ?? null;
        if (!is_numeric($t) || !is_finite((float) $t) || (float) $t < 0) return;
        $t = (float) $t;
        $this->advance($t);
        $this->coverage[] = $t;
        if (count($this->coverage) > 15000) throw new InvalidArgumentException('ODIN: cobertura GLOBAL excesiva.');

        $id = $a[1] ?? null;
        $type = $a[3] ?? null;
        if (!is_string($id) || $id === '' || strlen($id) > 100
            || !in_array($type, ['ship', 'vehicle', 'aircraft'], true)
            || !is_string($a[2] ?? null) || !self::point($a[4] ?? null)
            || !is_bool($a[7] ?? null)) return;

        $class = strtolower($a[2]);
        if ($type === 'ship') $kind = 'ship';
        elseif ($type === 'vehicle') {
            // Fixed emplacement, not an AT vehicle. The addon reports it as vehicle.
            if (preg_match('/(?:static|mortar|ametralladora_pesada|hmg|gmg|\.50_elevada)/i', $class)) return;
            $kind = 'vehicle';
        } else {
            // Aircraft is an umbrella category in GLOBAL. Never call a plane a heli.
            $kind = $this->known[$id]['kind'] ?? '';
            if ($kind === '') {
                if (preg_match('/(?:m900|mh[\-_]?6[0-9]|uh[\-_]?60|ah[\-_]?6[0-9]|mi[\-_]?(?:8|17|24|35)|helicopter|heli_)/i', $class)) $kind = 'helicopter';
                elseif (preg_match('/(?:cessna|plane|fixedwing|c[_-]?130|a[_-]?10|su[_-]?25|f[_-]?16|f[_-]?18|fa[_-]?18|f[_-]?35|mig[_-]?29|a164|jet|fighter|l[_-]?39|av8b)/i', $class)) $kind = 'plane';
                else return; // Cannot reliably classify other aircraft without CfgVehicles.
            }
        }
        if (!in_array($kind, ['vehicle', 'ship', 'helicopter', 'plane'], true)) return;
        $this->recent[$id][] = [
            't'=>$t, 'pos'=>$a[4], 'alive'=>$a[7], 'kind'=>$kind,
            'flight'=>in_array($kind, ['plane','helicopter'],true) ? self::airState($a[4], $a[6] ?? null) : 'ground',
            'side'=>$a[8] ?? null, 'hostile'=>$this->known[$id]['hostile'] ?? false,
            'friendly'=>$this->known[$id]['friendly'] ?? false,
        ];
        if (++$this->samples > 100000 || count($this->recent) > 15000
            || count($this->recent[$id]) > 2000) {
            throw new InvalidArgumentException('ODIN: demasiados objetivos GLOBAL.');
        }
    }

    public function impact(float $t, int $owner, string $shot, string $category, string $weapon, array $pos): void
    {
        if ($owner <= 0 || !self::point($pos) || $shot === '' || strlen($shot) > 100) return;
        $mode = self::mode($category, $weapon);
        if ($mode === null) return;
        $key = $owner.':'.$shot;
        if (!isset($this->pending[$key]) && !isset($this->results[$key])) {
            $this->pending[$key] = compact('t', 'key', 'owner', 'mode', 'pos');
        }
        if (count($this->pending) + count($this->results) > 100000) {
            throw new InvalidArgumentException('ODIN: demasiados lanzamientos GLOBAL.');
        }
    }

    /** A hit signal proves a projectile collision, but NOT which entity was struck. */
    public function collision(float $t, int $owner, string $shot, array $pos): void
    {
        if ($owner <= 0 || !self::point($pos) || $shot === '' || strlen($shot) > 100) return;
        $key = $owner.':'.$shot;
        if (!isset($this->collisionSignals[$key])) $this->collisionSignals[$key] = ['t'=>$t,'pos'=>$pos];
        if (count($this->collisionSignals) > 100000) throw new InvalidArgumentException('ODIN: demasiados impactos de proyectil.');
    }

    public static function mode(string $category, string $weapon): ?string
    {
        if ($category === 'aaMissile' || (in_array($category, ['atMissile', 'missile'], true)
            && OdinAtAttribution::isAntiAir($weapon))) return 'aa';
        if (in_array($category, ['atRocket', 'atMissile'], true)
            && !OdinAtAttribution::isAntiAir($weapon)) return 'at';
        return null;
    }

    public function advance(float $t): void
    {
        if ($t < $this->clock + 1.0) return;
        $this->clock = $t;
        $this->resolve($t-self::AFTER-1.0);
        $old = $t-self::KEEP;
        foreach ($this->recent as $id=>$list) {
            $filtered = array_values(array_filter($list, static fn($s)=>$s['t'] >= $old));
            $this->samples -= count($list)-count($filtered);
            if ($filtered) $this->recent[$id] = $filtered;
            else unset($this->recent[$id]);
        }
        $this->coverage = array_values(array_filter($this->coverage, static fn($time)=>$time >= $old));
        foreach ($this->known as $id=>$info) {
            if ($info['t'] < $t-30 && !isset($this->recent[$id])) unset($this->known[$id]);
        }
    }

    private function resolve(float $until): void
    {
        foreach ($this->pending as $key=>$impact) {
            if ($impact['t'] > $until) continue;
            $t = $impact['t'];
            $covered = false;
            foreach ($this->coverage as $observed) {
                if (abs($observed-$t) <= self::AFTER) { $covered=true; break; }
            }
            if (!$covered) {
                $this->results[$key] = ['resolved'=>false, 'hit'=>false, 'destroyed'=>false];
                unset($this->pending[$key]);
                continue;
            }
            $candidates=[];
            foreach ($this->recent as $id=>$observations) {
                $live=null; $dead=null; $kind=null; $hostile=false; $friendly=false;
                foreach ($observations as $sample) {
                    $dt=$sample['t']-$t;
                    if ($dt < -self::BEFORE || $dt > self::AFTER) continue;
                    $kind = $sample['kind'];
                    if ($sample['hostile']) $hostile = true;
                    if ($sample['friendly']) $friendly = true;
                    if ($sample['alive'] && $dt <= 0 && ($live===null || $sample['t']>$live['t'])) $live=$sample;
                    if (!$sample['alive'] && $dt >= -self::DEAD_BEFORE
                        && ($dead===null || $sample['t']<$dead['t'])) $dead=$sample;
                }
                if ($live === null || $kind === null || $friendly) continue;
                $isAircraft = in_array($kind, ['helicopter','plane'], true);
                // Airborne splash: any identified aircraft. Grounded aircraft: AT.
                // Unknown flight state: neither accolade is safely attributable.
                if ($impact['mode'] === 'aa' && (!$isAircraft || $live['flight'] !== 'air')) continue;
                if ($impact['mode'] === 'at' && !in_array($kind, ['vehicle','ship'], true)
                    && !($isAircraft && $live['flight'] === 'ground')) continue;

                $nearLive = self::near($impact['pos'],$live['pos']);
                $nearDead = $dead !== null && self::near($impact['pos'],$dead['pos']);
                if (!$nearLive && !$nearDead) continue;
                // The same entity must have been alive before the endpoint;
                // a pre-existing wreck cannot be credited as a hit/destruction.
                if ($dead !== null && $dead['t']<$live['t']) $dead=null;
                $candidates[$id] = ['kind'=>$impact['mode'] === 'at' && $isAircraft ? 'vehicle' : $kind,
                    'ground_aircraft'=>$impact['mode'] === 'at' && $isAircraft,
                    'hostile'=>$hostile, 'dead'=>$dead!==null && $nearDead,
                    'dead_at'=>$dead['t'] ?? null];
            }
            $collision = $this->collisionSignals[$key] ?? null;
            $reportedHit = $collision !== null
                && abs($collision['t']-$t) <= 2.0
                && self::near($collision['pos'], $impact['pos']);
            // Corroboration requires the exact shot ID to have its own collision event.
            // A projectile endpoint by itself can be a miss, expiry, or detonation in air.
            if (!$reportedHit) $candidates = [];
            if (count($candidates)===1) {
                $id=array_key_first($candidates); $candidate=$candidates[$id];
                $this->results[$key] = [
                    'resolved'=>true, 'hit'=>true, 'destroyed'=>false,
                    'target'=>$id, 'kind'=>$candidate['kind'], 'hostile'=>$candidate['hostile'],
                    'ground_aircraft'=>$candidate['ground_aircraft'],
                    'kill_candidate'=>$candidate['dead'], 'dead_at'=>$candidate['dead_at'],
                ];
            } else {
                // More than one eligible object in the blast radius is ambiguous.
                $this->results[$key] = ['resolved'=>count($candidates)===0, 'hit'=>false, 'destroyed'=>false];
            }
            unset($this->pending[$key], $this->collisionSignals[$key]);
        }
    }

    /** @return array<string,array<string,mixed>> Key = shooter ID + projectile ID. */
    public function finish(): array
    {
        $this->resolve(INF);
        $byTarget=[];
        foreach ($this->results as $key=>$result) {
            if ($result['hit'] && ($result['kill_candidate'] ?? false)) {
                $byTarget[$result['target']][] = $key;
            }
        }
        foreach ($byTarget as $keys) {
            if (count($keys)===1) $this->results[$keys[0]]['destroyed']=true;
        }
        foreach ($this->results as &$result) {
            unset($result['kill_candidate'], $result['dead_at']);
        }
        unset($result);
        return $this->results;
    }
}
