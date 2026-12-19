<?php

namespace App\Services\Statistics;

use InvalidArgumentException;

/**
 * Conservative AT accuracy estimate from ordnance endpoints and observed ground contacts.
 *
 * A projectile endpoint proves that a missile/rocket ended, not that it hit a vehicle.
 * Only a spatially corroborated hostile ground vehicle (or a recently corroborated
 * formerly-hostile, stationary, now-empty vehicle) can resolve a shot as an AT target.
 * Does not infer vehicle destruction. Works with sparse/reordered ODIN CONTACTS.
 */
final class OdinAtAttribution
{
    private const DIRECT_BEFORE = 8.0;
    private const DIRECT_AFTER = 3.0;
    private const EMPTY_AFTER = 60.0;
    private const STABLE_AFTER = 65.0;
    private const CREW_WINDOW = 30.0;
    private const HOSTILE_HISTORY = 900.0;
    private const FINALIZE = 130.0;
    private const HIT_RADIUS = 8.0;
    private const TARGET_RADIUS = 50.0;
    private const CREW_RADIUS = 20.0;
    private const STABLE_RADIUS = 3.0;

    private array $vehicles = [];
    private array $formerlyHostile = [];
    private array $hostileCrew = [];
    private array $impacts = [];
    private array $results = [];
    private int $samples = 0;
    private float $clock = 0.0;

    private static function point(mixed $value): bool
    {
        return is_array($value) && count($value) >= 3
            && is_numeric($value[0]) && is_numeric($value[1]) && is_numeric($value[2]);
    }

    private static function distance(array $a, array $b): float
    {
        return sqrt(($a[0]-$b[0]) ** 2 + ($a[1]-$b[1]) ** 2 + ($a[2]-$b[2]) ** 2);
    }

    /** Strictly classify known anti-air weapons even when the RPT labels them 'atMissile'. */
    public static function isAntiAir(string $weapon): bool
    {
        return (bool) preg_match('/(?:\bFIM[\s-]*92\w*\b|\bstinger\b|\bigla\b|\bstrela\b|\bverba\b|\bstarstreak\b|\bmistral\b|\bpiorun\b|\bRBS[\s-]*70\b|\bFN[\s-]*6\b|\bQW[\s-]*2\b|\b9K38\b|\b9K333\b)/i', $weapon);
    }

    private static function isGround(string $type, string $kind, string $relation): bool
    {
        $type = strtolower(trim($type));
        if (in_array($type, ['helicopter', 'plane', 'air', 'ship', 'boat', 'staticweapon', 'uav'], true)) return false;
        // Legacy emitters may omit the vehicle subtype for explicitly hostile contacts.
        if ($type === '') return $kind === 'vehicle' && $relation === 'hostile';
        return in_array($type, ['wheeledapc', 'trackedapc', 'apc', 'tank', 'car', 'truck', 'wheeled', 'tracked'], true);
    }

    public function advance(float $time): void
    {
        if ($time <= $this->clock + 1) return;
        $this->clock = $time;
        $this->resolve($time-self::FINALIZE);
        $old = $time-145;
        foreach ($this->vehicles as $key => $observations) {
            $before = count($observations);
            $observations = array_filter($observations, static fn ($s) => $s['t'] >= $old);
            $this->samples -= $before-count($observations);
            if ($observations) $this->vehicles[$key] = $observations;
            else unset($this->vehicles[$key]);
        }
        $this->hostileCrew = array_values(array_filter($this->hostileCrew, static fn ($s) => $s['t'] >= $time-170));
        foreach ($this->formerlyHostile as $key => $t) {
            if ($t < $time-self::HOSTILE_HISTORY-15) unset($this->formerlyHostile[$key]);
        }
    }

    public function contact(float $time, array $c): void
    {
        if (!self::point($c[3]??null)) return;
        $kind = $c[2]??null;
        $relation = $c[8]??null;
        if (!is_string($kind) || !is_string($relation)) return;
        $alive = $c[4]??null;
        if ($kind === 'ai' && $relation === 'hostile' && $alive === true) {
            $this->hostileCrew[] = ['t'=>$time, 'pos'=>$c[3]];
            if (count($this->hostileCrew) > 25000) throw new InvalidArgumentException('ODIN: demasiados contactos AT de infantería.');
            return;
        }
        if (!in_array($kind, ['vehicle', 'emptyVehicle'], true)) return;
        $key = $c[0]??null;
        if (!is_string($key) || $key === '' || strlen($key) > 100) return;
        if (!self::isGround((string)($c[6]??''), $kind, $relation)) return;
        if ($relation === 'friendly') unset($this->formerlyHostile[$key]);
        if ($kind === 'vehicle' && $alive === true && $relation === 'hostile') {
            $this->formerlyHostile[$key] = $time;
        }
        ++$this->samples;
        $this->vehicles[$key][] = [
            't'=>$time, 'pos'=>$c[3], 'kind'=>$kind,
            'hostile'=>$kind === 'vehicle' && $alive === true && $relation === 'hostile',
            'empty'=>$kind === 'emptyVehicle' && $alive === true && $relation === 'unknown',
        ];
        if ($this->samples > 100000 || count($this->vehicles) > 15000
            || count($this->vehicles[$key]) > 2000 || count($this->formerlyHostile) > 50000) {
            throw new InvalidArgumentException('ODIN: demasiados contactos AT.');
        }
    }

    public function impact(float $time, int $owner, string $shot, array $pos): void
    {
        if ($owner <= 0 || !self::point($pos) || $shot === '' || strlen($shot) > 100) return;
        $key = $owner.':'.$shot;
        if (!isset($this->impacts[$key]) || $time < $this->impacts[$key]['t']) {
            $this->impacts[$key] = ['t'=>$time, 'pos'=>$pos];
        }
        if (count($this->impacts) > 100000) throw new InvalidArgumentException('ODIN: demasiados impactos AT.');
    }

    private function crewNearby(float $time, array $pos): bool
    {
        foreach ($this->hostileCrew as $crew) {
            if (abs($crew['t']-$time) <= self::CREW_WINDOW
                && self::distance($crew['pos'], $pos) <= self::CREW_RADIUS) return true;
        }
        return false;
    }

    private function stationaryAfter(array $observations, array $first, float $impactTime): bool
    {
        foreach ($observations as $later) {
            if (!$later['empty'] || $later['t'] <= $first['t']
                || $later['t']-$first['t'] > self::STABLE_AFTER
                || $later['t']-$impactTime > self::FINALIZE) continue;
            if (self::distance($later['pos'], $first['pos']) <= self::STABLE_RADIUS) return true;
        }
        return false;
    }

    private function resolve(float $until): void
    {
        foreach ($this->impacts as $key => $impact) {
            if ($impact['t'] > $until) continue;
            $t = $impact['t']; $best = INF; $considered = false;
            foreach ($this->vehicles as $id => $observations) {
                foreach ($observations as $s) {
                    $valid = $s['hostile'] && $s['t'] >= $t-self::DIRECT_BEFORE
                        && $s['t'] <= $t+self::DIRECT_AFTER;
                    if (!$valid && $s['empty'] && $s['t'] >= $t
                        && $s['t'] <= $t+self::EMPTY_AFTER
                        && isset($this->formerlyHostile[$id]) && $this->formerlyHostile[$id] <= $t
                        && $this->formerlyHostile[$id] >= $t-self::HOSTILE_HISTORY
                        && $this->crewNearby($t, $s['pos'])
                        && $this->stationaryAfter($observations, $s, $t)) {
                        $valid = true;
                    }
                    if (!$valid) continue;
                    $distance = self::distance($impact['pos'], $s['pos']);
                    if ($distance > self::TARGET_RADIUS) continue;
                    $considered = true;
                    $best = min($best, $distance);
                }
            }
            $this->results[$key] = ['resolved'=>$considered, 'hit'=>$best <= self::HIT_RADIUS];
            unset($this->impacts[$key]);
        }
    }

    /** @return array<string,array{resolved:bool,hit:bool}> */
    public function finish(): array
    {
        $this->resolve(INF);
        return $this->results;
    }
}
