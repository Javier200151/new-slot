<?php

namespace App\Services\Statistics;

use Carbon\CarbonImmutable;

/** A week counts once only when TWO official operations were celebrated. */
final class BadgeWeekStreak
{
    /**
     * @param array<int,array{date:string,id:int,users:array<int,int>}> $events
     * @return array<int,array{current:int,best:int,from:?string,to:?string,active:bool,events:int}>
     */
    public static function calculate(array $events): array
    {
        $weeks = [];
        $total = [];
        foreach ($events as $event) {
            $date = CarbonImmutable::parse($event['date'], 'Europe/Madrid');
            $key = $date->startOfWeek()->toDateString();
            $weeks[$key][] = $event + ['_day' => $date->dayOfWeekIso];
            foreach (array_unique($event['users']) as $uid) {
                $total[$uid][(int) $event['id']] = true;
            }
        }
        ksort($weeks);
        $result = [];
        foreach ($weeks as $weekEvents) {
            usort($weekEvents, fn ($a, $b) => strcmp($a['date'], $b['date']) ?: ($a['id'] <=> $b['id']));
            // Prefer official Tuesday/Friday. Any other operation of the same week may replace a missing date.
            $first = collect($weekEvents)->first(fn ($e) => $e['_day'] === 2);
            $last = collect($weekEvents)->first(fn ($e) => $e['_day'] === 5 && $e['id'] !== ($first['id'] ?? null));
            if ($first === null) {
                $first = collect($weekEvents)->first(fn ($e) => $e['id'] !== ($last['id'] ?? null) &&
                    ($last===null || substr($e['date'],0,10)!==substr($last['date'],0,10)));
            }
            if ($last === null) {
                $last = collect(array_reverse($weekEvents))->first(fn ($e) => $e['id'] !== ($first['id'] ?? null) &&
                    ($first===null || substr($e['date'],0,10)!==substr($first['date'],0,10)));
            }
            if ($first === null || $last === null || $first['id'] === $last['id'] ||
                substr($first['date'],0,10)===substr($last['date'],0,10)) {
                // No replacement: this week neither adds to nor breaks a streak.
                continue;
            }
            $participants = array_intersect(array_unique($first['users']), array_unique($last['users']));
            $set = array_fill_keys($participants, true);
            foreach ($result as $uid => &$row) {
                if (!isset($set[$uid])) {
                    $row['current'] = 0;
                }
            }
            unset($row);
            foreach ($set as $uid => $_) {
                $r = $result[$uid] ?? ['current'=>0,'best'=>0,'from'=>null,'to'=>null,'active'=>false,'events'=>0];
                $r['current']++;
                if ($r['current'] === 1) {
                    $r['_start'] = min($first['date'], $last['date']);
                }
                if ($r['current'] > $r['best']) {
                    $r['best'] = $r['current'];
                    $r['from'] = $r['_start'];
                    $r['to'] = max($first['date'], $last['date']);
                    $r['active'] = true;
                } elseif ($r['current'] === $r['best']) {
                    $r['from'] = $r['_start'];
                    $r['to'] = max($first['date'], $last['date']);
                    $r['active'] = true;
                }
                $result[$uid] = $r;
            }
        }
        foreach ($result as $uid => &$row) {
            $row['events'] = count($total[$uid] ?? []);
            // 'In progress' describes the CURRENT best run, not the last calendar day being today.
            $row['active'] = $row['best'] > 0 && $row['current'] === $row['best'];
            unset($row['_start']);
        }
        unset($row);
        return $result;
    }
}
