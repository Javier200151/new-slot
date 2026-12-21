<?php

namespace App\Services\Statistics;

use App\Models\Event;
use App\Models\StatisticBadge;
use App\Models\User;
use App\Services\Odin\OdinCatalog;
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

        // A recorded duration is credited to CURRENT ORBAT members even if no
        // player identifier was resolved from ODIN telemetry.
        $durations = DB::table('odin_statistics_sessions as s')
            ->join('odin_recordings as r','r.id','=','s.recording_id')
            ->join('odin_revisions as v',function ($join): void {
                $join->on('v.id','=','s.revision_id')->on('v.id','=','r.current_revision_id')
                    ->on('v.recording_id','=','r.id');
            })
            ->join('odin_imports as i','i.id','=','v.import_id')
            ->where('s.event_id',$event->id)->where('r.operation_id',$event->id)
            ->where('s.algorithm',OdinMetricExtractor::VERSION)
            ->where('s.closed',true)->where('r.is_hidden',false)->where('r.policy_blocked',false)
            ->where('v.status','ready')->where('i.status','lista')->where('v.player_samples','>',0)
            ->pluck('s.duration_seconds','s.recording_id')->all();

        $recordQuery = DB::table('odin_statistics_sessions as s')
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
            ->select('s.recording_id', 's.closed', 's.duration_seconds', 'p.user_id', 'p.player_id', 'p.metrics', 'u.nick', 'u.status_id');
        $accessible = [];
        if (Schema::hasColumn('odin_statistics_players', 'evidence') && Schema::hasTable('pages') && OdinCatalog::canView($viewer)) {
            $accessible = app(OdinCatalog::class)->query($viewer)->where('r.operation_id', $event->id)->pluck('r.id')->flip()->all();
            $recordQuery->addSelect('p.evidence');
        }
        $records = $recordQuery->get();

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
                'status_id' => (int) $record->status_id, 'metrics' => [], 'links' => ['friendly_in'=>[], 'friendly_out'=>[]],
                'sessions' => [], 'complete' => true, 'evidence' => []];
            $person = &$people[$id];
            $person['sessions'][$record->recording_id] = true;
            if (isset($accessible[$record->recording_id])) {
                $person['evidence'][] = ['recording' => $record->recording_id, 'duration' => (float) $record->duration_seconds,
                    'player' => (int) $record->player_id, 'stored' => json_decode((string) ($record->evidence ?? ''), true)];
            }
            if (!(bool) $record->closed || empty($metrics['full_coverage'])) {
                $person['complete'] = false;
            }
            foreach ($metrics as $key => $value) {
                if (in_array($key,['friendly_in','friendly_out'],true) && is_array($value)) {
                    foreach ($value as $otherId=>$amount) {
                        if (ctype_digit((string)$otherId) && is_numeric($amount))
                            $person['links'][$key][$otherId] = ($person['links'][$key][$otherId]??0)+(int)$amount;
                    }
                    continue;
                }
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
        $groups = [];
        $linkedIds = [];
        foreach ($people as $person) foreach ($person['links'] as $links)
            foreach (array_keys($links) as $uid) $linkedIds[]=(int)$uid;
        $linkedNames = $linkedIds ? DB::table('users')->whereNull('deleted_at')
            ->whereIn('id',array_unique($linkedIds))->pluck('nick','id')->all() : [];

        $badges = StatisticBadge::query()->where('is_active', true)
            ->where('show_public', true)
            ->whereIn('metric', array_keys(array_filter(MetricCatalog::PLAYER,
                static fn (array $definition): bool => $definition[2] === 'odin')))
            ->orderBy('display_order')->orderBy('id')->get();

        foreach ($badges as $badge) {
            if ($badge->metric === 'unconscious_avg' || !$this->matchesEventFilters($badge, $event)) {
                continue;
            }
            if ($badge->metric === 'hours') {
                $ids = app(CommunityMetrics::class)->currentMemberIdsForEvent((int)$event->id);
                $members = DB::table('users')->whereIn('id',$ids)->whereNull('deleted_at')
                    ->whereNotNull('promo_id')->orderBy('nick')->pluck('nick')->all();
                $seconds = (int)round(array_sum($durations));
                if ($members && $seconds>0) $groups[] = [
                    'badge'=>$badge, 'label'=>'Tiempo aportado a todos los inscritos', 'unit'=>'',
                    'top'=>[], 'self'=>null, 'participants'=>count($members),
                    'common_duration'=>self::durationLabel($seconds), 'members'=>$members,
                ];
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
                    'moments' => self::moments($badge->metric, $person['evidence']),
                    'detail' => self::detail($badge->metric, $person['metrics'] + ['friendly_in'=>$person['links']['friendly_in'], 'friendly_out'=>$person['links']['friendly_out'], '_names'=>$linkedNames]),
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

    /** Public replay links contain only timestamps and generic metric labels, never GLOBAL details. */
    public static function moments(string $metric, array $sessions): array
    {
        $keys = match ($metric) {
            'at_accuracy' => ['at_hits'], 'aa_accuracy' => ['aa_hits'],
            'walk_km', 'walk_avg', 'hours', 'hours_avg' => [],
            'unconscious_minutes', 'unconscious_avg_minutes', 'unconscious_max_minutes' => ['unconscious'],
            default => [$metric],
        };
        $out = [];
        foreach ($sessions as $session) {
            foreach ($keys as $key) {
                foreach (($session['stored']['items'][$key] ?? []) as $item) {
                    if (!is_numeric($item['t'] ?? null)) continue;
                    $t = (float) $item['t'];
                    if (!is_finite($t) || $t < 0 || $t > $session['duration']) continue;
                    $out[] = ['time' => self::durationLabel((int) floor($t)),
                        'seconds' => $t, 'recording' => $session['recording'],
                        'start' => max(0, $t - 10), 'player' => $session['player'] ?? null,
                        'label' => in_array($key, ['heli_destroyed','at_hits','aa_hits','at_vehicle_destroyed','at_ship_destroyed','heli_hits','at_vehicle_hits','at_ship_hits'], true)
                            ? 'Lanzamiento asociado (estimado)' : 'Acción registrada'];
                }
            }
        }
        return $out;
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
            'no_unconscious', 'no_unconscious_pct', 'no_unconscious_streak' => 'unconscious',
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
            'no_unconscious', 'no_unconscious_streak' => $complete ? ($value === 0.0 ? 1.0 : 0.0) : null,
            'no_unconscious_pct' => $complete ? ($value === 0.0 ? 100.0 : 0.0) : null,
            'no_friendly' => $complete ? ($value === 0.0 ? 1.0 : 0.0) : null,
            default => $value,
        };
    }

    public static function durationLabel(int $seconds): string
    {
        return sprintf('%02d:%02d:%02d', intdiv($seconds,3600), intdiv($seconds%3600,60), $seconds%60);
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
            'fall', 'explosion', 'unconscious', 'recoveries', 'no_unconscious', 'no_unconscious_pct', 'no_unconscious_streak' =>
                ['unconscious'=>'Inconsciencias','fall'=>'Caídas estimadas', 'explosion'=>'Explosiones estimadas',
                    'recoveries'=>'Recuperaciones'],
            default => [$metric => MetricCatalog::PLAYER[$metric][0] ?? $metric],
        };
        if (in_array($metric,['friendly_hits','friendly_received'],true)) {
            $kind=$metric==='friendly_hits'?'friendly_out':'friendly_in';
            $label=$metric==='friendly_hits'?'Víctimas':'Autores';
            $names=$data['_names']??[];$parts=[];
            foreach (($data[$kind]??[]) as $uid=>$count)
                $parts[] = ($names[(int)$uid]??'Jugador #'.(int)$uid).' ('.(int)$count.')';
            return $label.': '.($parts ? implode(' · ',$parts) : 'ninguno');
        }
        $parts = [];
        foreach ($keys as $key => $label) {
            if (isset($data[$key])) {
                $parts[] = $label.': '.number_format((float)$data[$key], 2, ',', '.');
            }
        }
        return implode(' · ', $parts) ?: 'Sin registros de esta métrica';
    }
}
