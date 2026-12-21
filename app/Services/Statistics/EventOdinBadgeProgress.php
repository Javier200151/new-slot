<?php

namespace App\Services\Statistics;

use App\Models\Event;
use App\Models\StatisticBadge;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only contributions from the current, authorized ODIN statistics revisions of ONE event. */
final class EventOdinBadgeProgress
{
    /** @return array<int,array{badge:StatisticBadge,label:string,unit:string,top:array,self:?array,participants:int}> */
    public function forEvent(Event $event, ?User $viewer): array
    {
        if (!config('odin.enabled') || ! $event->activity ||
            !Schema::hasTable('odin_statistics_sessions') ||
            !Schema::hasTable('odin_statistics_players') ||
            !Schema::hasTable('statistic_badges')) {
            return [];
        }

        $records = DB::table('odin_statistics_sessions as s')
            ->join('odin_recordings as r', 'r.id', '=', 's.recording_id')
            ->join('odin_revisions as v', function ($join): void {
                $join->on('v.id', '=', 's.revision_id')
                    ->on('v.id', '=', 'r.current_revision_id')
                    ->on('v.recording_id', '=', 'r.id');
            })
            ->join('odin_imports as i', 'i.id', '=', 'v.import_id')
            ->join('odin_statistics_players as p', 'p.recording_id', '=', 's.recording_id')
            ->join('users as u', 'u.id', '=', 'p.user_id')
            ->where('s.event_id', $event->id)
            ->where('r.operation_id', $event->id)
            ->where('s.algorithm', OdinMetricExtractor::VERSION)
            ->where('r.is_hidden', false)
            ->where('r.policy_blocked', false)
            ->where('v.status', 'ready')
            ->where('i.status', 'lista')
            ->where('v.player_samples', '>', 0)
            ->whereNotNull('p.user_id')
            ->whereNull('u.deleted_at')
            ->select('s.recording_id', 's.closed', 'p.user_id', 'p.metrics', 'u.nick', 'u.status_id')
            ->get();

        if ($records->isEmpty()) {
            return [];
        }

        // The user must have identifiable telemetry in THIS event to receive a personal row.
        // Being assigned to an ORBAT slot alone does not establish participation.
        $people = [];
        foreach ($records as $record) {
            $metrics = json_decode($record->metrics, true);
            if (!is_array($metrics)) {
                continue;
            }
            $id = (int) $record->user_id;
            $people[$id] ??= ['id' => $id, 'nick' => (string) $record->nick,
                'status_id' => (int) $record->status_id, 'metrics' => [],
                'sessions' => [], 'complete' => true];
            $person = &$people[$id];
            $person['sessions'][$record->recording_id] = true;
            if (!(bool) $record->closed || empty($metrics['full_coverage'])) {
                $person['complete'] = false;
            }
            foreach ($metrics as $key => $value) {
                if (!is_numeric($value)) {
                    continue;
                }
                if ($key === 'unconscious_max_seconds') {
                    $person['metrics'][$key] = max((float) ($person['metrics'][$key] ?? 0), (float) $value);
                } else {
                    $person['metrics'][$key] = ($person['metrics'][$key] ?? 0) + (float) $value;
                }
            }
            unset($person);
        }
        if (!$people) {
            return [];
        }

        $groups = [];
        $badges = StatisticBadge::query()->where('is_active', true)
            ->where('show_public', true)
            ->whereIn('metric', array_keys(array_filter(MetricCatalog::PLAYER,
                static fn (array $definition): bool => $definition[2] === 'odin')))
            ->orderBy('display_order')->orderBy('id')->get();

        foreach ($badges as $badge) {
            if (!$this->matchesEventFilters($badge, $event)) {
                continue;
            }
            $entries = [];
            foreach ($people as $person) {
                if ($badge->filter_status && (int) $badge->filter_status !== $person['status_id']) {
                    continue;
                }
                $value = self::metricValue($badge->metric, $person['metrics'], count($person['sessions']), $person['complete']);
                if ($value === null || !is_finite($value)) {
                    continue;
                }
                $entries[] = [
                    'id' => $person['id'], 'nick' => $person['nick'], 'value' => round($value, 3),
                    'detail' => self::detail($badge->metric, $person['metrics']),
                ];
            }
            // No update to this metric in this event: do not show a decorative/empty badge.
            if (!array_filter($entries, static fn (array $entry): bool => $entry['value'] > 0)) {
                continue;
            }
            // Rankings only include actual positive contributions; an identified viewer
            // outside those places still receives a personal zero.
            $ranking = array_values(array_filter($entries, static fn (array $e): bool => $e['value'] > 0));
            usort($ranking, static function (array $a, array $b) use ($badge): int {
                $delta = $a['value'] <=> $b['value'];
                return ($badge->direction === 'asc' ? $delta : -$delta) ?: ($a['id'] <=> $b['id']);
            });
            $top = array_slice($ranking, 0, 3);
            $viewerRow = null;
            if ($viewer && isset($people[(int) $viewer->id]) &&
                (!$badge->filter_status || (int)$badge->filter_status === $people[(int)$viewer->id]['status_id']) &&
                !in_array((int)$viewer->id, array_column($top, 'id'), true)) {
                $viewerRow = collect($entries)->firstWhere('id', (int)$viewer->id)
                    ?? ['id' => (int)$viewer->id, 'nick' => (string)$people[(int)$viewer->id]['nick'],
                        'value' => 0, 'detail' => self::detail($badge->metric, $people[(int)$viewer->id]['metrics'])];
            }
            $groups[] = [
                'badge' => $badge,
                'label' => MetricCatalog::PLAYER[$badge->metric][0],
                'unit' => MetricCatalog::PLAYER[$badge->metric][1],
                'top' => $top, 'self' => $viewerRow, 'participants' => count($people),
            ];
        }
        return $groups;
    }

    private function matchesEventFilters(StatisticBadge $badge, Event $event): bool
    {
        $activity = $event->activity;
        foreach (['platform' => 'platform_id', 'activity_type' => 'activity_type_id',
            'map' => 'map_id', 'campaign' => 'campaign_id'] as $filter => $field) {
            $selected = $badge->{'filter_'.$filter};
            if ($selected && (int)$selected !== (int)$activity->{$field}) {
                return false;
            }
        }
        $date = CarbonImmutable::parse($event->date);
        return match ($badge->filter_period ?: 'all') {
            '1m' => $date->gte(now()->subMonth()),
            '3m' => $date->gte(now()->subMonths(3)),
            '6m' => $date->gte(now()->subMonths(6)),
            '12m' => $date->gte(now()->subMonths(12)),
            'year' => $date->year === now()->year,
            default => true,
        };
    }

    /** Exact per-event metric calculation. Rates use summed numerators/denominators, never summed percentages. */
    public static function metricValue(string $metric, array $d, int $sessions, bool $complete): ?float
    {
        $base = match ($metric) {
            'hours', 'hours_avg' => 'seconds', 'walk_km', 'walk_avg' => 'walk_m',
            'unconscious_avg' => 'unconscious', 'deaths_avg' => 'deaths',
            'friendly_avg' => 'friendly_hits', 'friendly_received_avg' => 'friendly_received',
            'wounds_avg' => 'wounds',
            'unconscious_minutes', 'unconscious_avg_minutes' => 'unconscious_seconds',
            'unconscious_max_minutes' => 'unconscious_max_seconds',
            'at_accuracy' => 'at_resolved', 'aa_accuracy' => 'aa_resolved',
            'no_unconscious', 'no_unconscious_pct' => 'unconscious',
            'no_friendly' => 'friendly_hits',
            default => $metric,
        };
        if (!array_key_exists($base, $d)) {
            return null;
        }
        $value = (float)$d[$base];
        return match ($metric) {
            'hours' => $value / 3600,
            'hours_avg' => $value / max(1, $sessions) / 3600,
            'walk_km' => $value / 1000,
            'walk_avg' => $value / max(1, $sessions) / 1000,
            'unconscious_avg', 'deaths_avg', 'friendly_avg', 'friendly_received_avg', 'wounds_avg' => $value / max(1, $sessions),
            'unconscious_minutes' => $value / 60,
            'unconscious_avg_minutes' => (float)($d['unconscious'] ?? 0) > 0 ? $value / (60 * $d['unconscious']) : null,
            'unconscious_max_minutes' => $value / 60,
            'at_accuracy' => $value > 0 && isset($d['at_hits']) ? 100 * $d['at_hits'] / $value : null,
            'aa_accuracy' => $value > 0 && isset($d['aa_hits']) ? 100 * $d['aa_hits'] / $value : null,
            'no_unconscious' => $complete ? ($value === 0.0 ? 1.0 : 0.0) : null,
            'no_unconscious_pct' => $complete ? ($value === 0.0 ? 100.0 : 0.0) : null,
            'no_friendly' => $complete ? ($value === 0.0 ? 1.0 : 0.0) : null,
            default => $value,
        };
    }

    /** Only persisted derived counts are displayed; never expose global entity tracks. */
    public static function detail(string $metric, array $data): string
    {
        $keys = match ($metric) {
            'at_accuracy', 'at_hits', 'at_misses', 'at_launches', 'at_vehicle_hits', 'at_vehicle_destroyed',
            'at_ship_hits', 'at_ship_destroyed' => ['at_launches'=>'Lanzamientos AT','at_resolved'=>'Evaluables',
                'at_hits'=>'Impactos estimados','at_misses'=>'Sin impacto','at_vehicle_hits'=>'Terrestres',
                'at_ship_hits'=>'Navales','at_ground_aircraft_hits'=>'Aeronaves en suelo'],
            'aa_accuracy', 'aa_launches', 'aa_hits', 'aa_misses', 'heli_hits', 'heli_destroyed' =>
                ['aa_launches'=>'Lanzamientos AA','aa_resolved'=>'Evaluables','aa_hits'=>'Impactos estimados',
                    'aa_misses'=>'Sin impacto','heli_hits'=>'Aeronaves alcanzadas estimadas',
                    'heli_destroyed'=>'Derribos estimados','plane_destroyed'=>'Aviones/cazas derribados'],
            'fall', 'explosion', 'unconscious', 'recoveries', 'no_unconscious', 'no_unconscious_pct' =>
                ['unconscious'=>'Inconsciencias','fall'=>'Caídas estimadas', 'explosion'=>'Explosiones estimadas',
                    'recoveries'=>'Recuperaciones'],
            default => [$metric => MetricCatalog::PLAYER[$metric][0] ?? $metric],
        };
        $parts = [];
        foreach ($keys as $key => $label) {
            if (isset($data[$key])) {
                $parts[] = $label.': '.number_format((float)$data[$key], 2, ',', '.');
            }
        }
        return implode(' · ', $parts) ?: 'Sin registros de esta métrica';
    }
}
