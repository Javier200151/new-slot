<?php

namespace App\Services\Statistics;

use App\Services\PublicStatisticsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/** Explorador independiente de los rankings de medallas. Nunca modifica las adjudicaciones. */
final class StatisticsExplorerService extends PublicStatisticsService
{
    public const ANALYSES = [
        'participants' => 'Jugadores: participaciones',
        'weekdays' => 'Jugadores: días de la semana',
        'companions' => 'Jugadores: compañeros de escuadra',
        'shared_squads' => 'Dos jugadores: operativos en la misma escuadra',
        'event_list' => 'Operativos y actividades: listado',
        'activities' => 'Actividades: ediciones celebradas',
        'event_players' => 'Operativos: jugadores inscritos',
        'maps_players' => 'Mapas: jugadores inscritos',
        'metopas' => 'Metopas: jugadores con más distinciones',
        'courses_frequency' => 'Cursos: cuántas ediciones se han impartido',
        'maps_frequency' => 'Mapas: frecuencia de uso',
        'addons_frequency' => 'Addons: frecuencia de uso',
        'odin_player' => 'ODIN: métricas de los jugadores',
    ];

    /** Extendemos el historial conservando únicamente la última asignación válida. */
    private function squads(): Builder
    {
        $now = DB::table('event_slots as s')->selectRaw('s.event_id, s.user_id, s.slot_group AS squad, s.slot_type_id')
            ->whereNotNull('s.user_id');
        $history = DB::table('event_slot_history as h')
            ->selectRaw('h.event_id, h.user_id, h.to_slot_group AS squad, h.to_slot_type_id AS slot_type_id')
            ->whereNotNull('h.event_id')->whereNotNull('h.user_id')->whereNotNull('h.to_slot_key')
            ->whereIn('h.action', ['assigned', 'moved'])
            ->whereRaw('h.id = (SELECT h2.id FROM event_slot_history h2 WHERE h2.event_id = h.event_id AND h2.user_id = h.user_id ORDER BY h2.created_at DESC, h2.id DESC LIMIT 1)')
            ->whereNotExists(static function (Builder $q): void {
                $q->selectRaw('1')->from('event_slots as current_squad')
                    ->whereColumn('current_squad.event_id', 'h.event_id')
                    ->whereColumn('current_squad.user_id', 'h.user_id');
            });
        return DB::query()->fromSub($now->unionAll($history), 'squad_part');
    }

    private function prepared(array $raw): array
    {
        $f = $this->normalized($raw);
        $f['analysis'] = array_key_exists($raw['analysis'] ?? '', self::ANALYSES) ? $raw['analysis'] : 'participants';
        $f['other_user'] = max(0, (int) ($raw['other_user'] ?? 0));
        $f['activity'] = max(0, (int) ($raw['activity'] ?? 0));
        $f['event'] = max(0, (int) ($raw['event'] ?? 0));
        $f['addon'] = max(0, (int) ($raw['addon'] ?? 0));
        $f['addons_active_only'] = (bool) ($raw['addons_active_only'] ?? true);
        $f['addons_include_unused'] = (bool) ($raw['addons_include_unused'] ?? false);
        $f['metopa'] = max(0, (int) ($raw['metopa'] ?? 0));
        $f['odin_metric'] = (string) ($raw['odin_metric'] ?? 'hours');
        if ((MetricCatalog::PLAYER[$f['odin_metric']][2] ?? '') !== 'odin') $f['odin_metric'] = 'hours';
        $f['squad'] = trim((string) ($raw['squad'] ?? ''));
        $f['weekday'] = in_array((int) ($raw['weekday'] ?? 0), range(1, 7), true) ? (int) $raw['weekday'] : 0;
        return $f;
    }

    private function scopedEvents(array $f): Builder
    {
        $q = $this->events($f);
        if ($f['activity']) $q->where('a.id', $f['activity']);
        if ($f['event']) $q->where('e.id', $f['event']);
        $this->extraEventFilters($q, $f);
        // Se incluyen SOLO operativos empezados; los cancelados ya están excluidos por events().
        return $q;
    }

    private function scopedParticipants(array $f): Builder
    {
        $q = $this->participantQuery($f);
        if ($f['activity']) $q->where('a.id', $f['activity']);
        if ($f['event']) $q->where('e.id', $f['event']);
        $this->extraEventFilters($q, $f);
        return $q;
    }


    /** WHERE portables para SQLite (tests) y MySQL 8 (producción). */
    private function extraEventFilters(Builder $q, array $f): void
    {
        $sqlite = DB::getDriverName() === 'sqlite';
        if ($f['weekday']) {
            if ($sqlite) $q->whereRaw("(CASE CAST(strftime('%w', e.date) AS INTEGER) WHEN 0 THEN 7 ELSE CAST(strftime('%w', e.date) AS INTEGER) END) = ?", [$f['weekday']]);
            else $q->whereRaw('(WEEKDAY(e.date) + 1) = ?', [$f['weekday']]);
        }
        if ($f['addon']) {
            if ($sqlite) $q->whereRaw("EXISTS (SELECT 1 FROM json_each(a.addons, '$.addon_ids') AS addon_item WHERE CAST(addon_item.value AS INTEGER) = ?)", [$f['addon']]);
            else $q->whereRaw("JSON_CONTAINS(COALESCE(JSON_EXTRACT(a.addons, '$.addon_ids'), JSON_ARRAY()), ?) = 1", [json_encode($f['addon'])]);
        }
    }

    private function weekdayMatches($date, int $weekday): bool
    {
        return !$weekday || CarbonImmutable::parse((string) $date, 'Europe/Madrid')->dayOfWeekIso === $weekday;
    }

    private function row(string $label, int $total, ?string $url = null, ?int $id = null): array
    {
        return ['label' => $label, 'total' => $total, 'url' => $url, 'id' => $id];
    }

    /** @return array{rows:array,description:string,filters:array} */
    public function explore(array $raw): array
    {
        $f = $this->prepared($raw);
        $type = $f['analysis'];
        $rows = [];
        $note = 'Se muestran inscripciones del ORBAT, no asistencia certificada. Un jugador cuenta una vez por operativo.';

        if ($type === 'participants' || $type === 'maps_players') {
            $q = $this->scopedParticipants($f);
            if ($type === 'maps_players' && !$f['map']) {
                $note = 'Selecciona un mapa para comparar sus jugadores habituales.';
            } else {
                if ($f['weekday']) {
                    $records = $q->select('e.id as event_id', 'e.date', 'u.id as player_id', 'u.nick')->distinct()->get();
                    $totals = [];
                    foreach ($records as $r) {
                        if (!$this->weekdayMatches($r->date, $f['weekday'])) continue;
                        $id = (int) $r->player_id;
                        $totals[$id]['label'] = (string) $r->nick;
                        $totals[$id]['total'] = ($totals[$id]['total'] ?? 0) + 1;
                    }
                    foreach ($totals as $id => $r) $rows[] = $this->row($r['label'], $r['total'], route('users.show', ['user' => $r['label']]), $id);
                } else {
                    foreach ($q->selectRaw('u.id AS player_id, u.nick AS player_name, COUNT(DISTINCT e.id) AS total')->groupBy('u.id', 'u.nick')->get() as $r) {
                        $rows[] = $this->row((string) $r->player_name, (int) $r->total, route('users.show', ['user' => $r->player_name]), (int) $r->player_id);
                    }
                }
            }
        } elseif ($type === 'weekdays') {
            $days = [1=>'Lunes',2=>'Martes',3=>'Miércoles',4=>'Jueves',5=>'Viernes',6=>'Sábado',7=>'Domingo'];
            $counts = array_fill_keys(array_keys($days), 0);
            foreach ($this->scopedParticipants($f)->select('e.id', 'e.date', 'part.user_id')->distinct()->get() as $r) {
                $day = CarbonImmutable::parse($r->date, 'Europe/Madrid')->dayOfWeekIso;
                if ($f['weekday'] && $f['weekday'] !== $day) continue;
                $counts[$day]++;
            }
            foreach ($days as $day => $name) {
                if (!$f['weekday'] || $day === $f['weekday']) $rows[] = $this->row($name, $counts[$day], null, $day);
            }
            $note = 'Cuenta participaciones por día de comienzo; una misma jornada puede incluir varios eventos y jugadores.';
        } elseif ($type === 'companions' || $type === 'shared_squads') {
            $user = $f['user'];
            if (!$user && $type === 'companions') {
                $q = $this->scopedEvents($f)
                    ->joinSub($this->squads(), 'p1', fn($j) => $j->on('p1.event_id', '=', 'e.id'))
                    ->joinSub($this->squads(), 'p2', fn($j) => $j->on('p2.event_id', '=', 'p1.event_id')->on('p2.squad', '=', 'p1.squad'))
                    ->join('users as first_player', 'first_player.id','=','p1.user_id')
                    ->join('users as second_player', 'second_player.id','=','p2.user_id')
                    ->whereColumn('p1.user_id','<','p2.user_id')
                    ->whereNotNull('p1.squad')->where('p1.squad','<>','')
                    ->whereNull('first_player.deleted_at')->whereNotNull('first_player.promo_id')
                    ->whereNull('second_player.deleted_at')->whereNotNull('second_player.promo_id');
                if ($f['status']) $q->where('first_player.status_id', $f['status'])->where('second_player.status_id',$f['status']);
                if ($f['role']) $q->where('p1.slot_type_id', $f['role']);
                foreach ($q->selectRaw('p1.user_id AS first_id, p2.user_id AS second_id, first_player.nick AS first_name, second_player.nick AS second_name, COUNT(DISTINCT e.id) AS total')
                    ->groupBy('p1.user_id','p2.user_id','first_player.nick','second_player.nick')->get() as $r) {
                    $rows[] = $this->row($r->first_name.' + '.$r->second_name, (int)$r->total);
                }
                $note = 'Parejas de jugadores que más han compartido la misma escuadra en un operativo.';
            } elseif (!$user || ($type === 'shared_squads' && !$f['other_user'])) {
                $note = 'Selecciona el primer jugador y, para comparar dos jugadores, selecciona también el segundo.';
            } elseif ($f['other_user'] === $user && $type === 'shared_squads') {
                $note = 'Debes seleccionar dos jugadores diferentes.';
            } else {
                $q = $this->scopedEvents($f)
                    ->joinSub($this->squads(), 'p1', fn($j) => $j->on('p1.event_id', '=', 'e.id'))
                    ->joinSub($this->squads(), 'p2', fn($j) => $j->on('p2.event_id', '=', 'p1.event_id')->on('p2.squad', '=', 'p1.squad'))
                    ->join('users as companion', 'companion.id', '=', 'p2.user_id')
                    ->whereNull('companion.deleted_at')->whereNotNull('companion.promo_id')
                    ->where('p1.user_id', $user)->where('p2.user_id', '<>', $user)
                    ->whereNotNull('p1.squad')->where('p1.squad', '<>', '');
                if ($f['other_user']) $q->where('p2.user_id', $f['other_user']);
                if ($f['squad'] !== '') $q->where('p1.squad',$f['squad']);
                if ($f['role']) $q->where('p1.slot_type_id', $f['role']);
                if ($f['status']) $q->where('companion.status_id', $f['status']);
                if ($f['weekday']) {
                    $records = $q->select('e.id as event_id','e.date','e.name as event_name','p1.squad','p2.user_id as companion_id','companion.nick')->distinct()->get();
                    $records = $records->filter(fn($r) => $this->weekdayMatches($r->date, $f['weekday']));
                } else {
                    $records = $q->select('e.id as event_id','e.date','e.name as event_name','p1.squad','p2.user_id as companion_id','companion.nick')->distinct()->get();
                }
                if ($type === 'shared_squads') {
                    foreach ($records as $r) {
                        $rows[] = $this->row(substr((string)$r->date, 0, 10).' · '.$r->event_name.' · '.$r->squad, 1, route('events.show', ['event' => $r->event_id]), (int)$r->event_id);
                    }
                    $note = 'Cada fila representa un operativo en el que ambos jugadores figuran en la misma escuadra.';
                } else {
                    $totals = [];
                    foreach ($records as $r) {
                        $id = (int) $r->companion_id;
                        $totals[$id]['label'] = (string) $r->nick;
                        $totals[$id]['total'] = ($totals[$id]['total'] ?? 0) + 1;
                    }
                    foreach ($totals as $id => $r) $rows[] = $this->row($r['label'], $r['total'], route('users.show', ['user' => $r['label']]), $id);
                }
            }
        } elseif ($type === 'event_list' || $type === 'event_players') {
            if ($type === 'event_players' && !$f['activity'] && !$f['event']) {
                $note = 'Selecciona un evento concreto o una actividad para obtener sus jugadores inscritos.';
            } elseif ($type === 'event_players') {
                $q = $this->scopedParticipants($f);
                foreach ($q->selectRaw('u.id AS player_id, u.nick AS player_name, COUNT(DISTINCT e.id) AS total')->groupBy('u.id', 'u.nick')->get() as $r) {
                    $rows[] = $this->row((string)$r->player_name, (int)$r->total, route('users.show', ['user'=>$r->player_name]), (int)$r->player_id);
                }
            } else {
                $q = $this->scopedEvents($f);
                if ($f['user'] || $f['role'] || $f['status']) {
                    $q->whereExists(function (Builder $exists) use ($f) {
                        $exists->selectRaw('1')->fromSub($this->assignments(), 'ep')
                            ->join('users as eu','eu.id','=','ep.user_id')->whereColumn('ep.event_id','e.id')
                            ->whereNull('eu.deleted_at')->whereNotNull('eu.promo_id');
                        if ($f['user']) $exists->where('ep.user_id', $f['user']);
                        if ($f['role']) $exists->where('ep.slot_type_id', $f['role']);
                        if ($f['status']) $exists->where('eu.status_id', $f['status']);
                    });
                }
                foreach ($q->select('e.id','e.name','e.date')->orderByDesc('e.date')->limit(1000)->get() as $r) {
                    if (!$this->weekdayMatches($r->date, $f['weekday'])) continue;
                    $rows[] = $this->row(substr((string)$r->date,0,10).' · '.$r->name, 1, route('events.show',['event'=>$r->id]), (int)$r->id);
                }
                $note = 'Listado de hasta 1000 eventos celebrados; para afinar utiliza fechas, tipo de actividad, mapa o jugador.';
            }
        } elseif ($type === 'activities') {
            $q = $this->scopedEvents($f);
            if ($f['user'] || $f['role'] || $f['status']) {
                $q->whereExists(function (Builder $exists) use ($f) {
                    $exists->selectRaw('1')->fromSub($this->assignments(), 'ep')
                        ->join('users as eu','eu.id','=','ep.user_id')->whereColumn('ep.event_id','e.id')
                        ->whereNull('eu.deleted_at')->whereNotNull('eu.promo_id');
                    if ($f['user']) $exists->where('ep.user_id', $f['user']);
                    if ($f['role']) $exists->where('ep.slot_type_id', $f['role']);
                    if ($f['status']) $exists->where('eu.status_id', $f['status']);
                });
            }
            foreach ($q->selectRaw('a.id AS activity_id, a.name AS activity_name, COUNT(DISTINCT e.id) AS total')->groupBy('a.id','a.name')->get() as $r) {
                $rows[] = $this->row((string)$r->activity_name, (int)$r->total, route('activities.show',['activity'=>$r->activity_id]), (int)$r->activity_id);
            }
        } elseif ($type === 'courses_frequency') {
            $rows = $this->courseEditionRows($f);
            if ($f['activity']) $rows = array_values(array_filter($rows, static fn($r)=>$r['id']===$f['activity']));
            // Una persona/rol/día puede filtrar el número de ediciones sin borrar
            // los cursos que tienen cero participaciones en ese ámbito.
            if ($f['user'] || $f['role'] || $f['status'] || $f['weekday'] || $f['event'] || $f['addon']) {
                $q = $this->scopedParticipants($f)->whereRaw("UPPER(TRIM(atype.name)) = 'CURSO'")
                    ->whereRaw("UPPER(TRIM(es.name)) = 'FINALIZADO'");
                $counts = $q->selectRaw('a.id AS course_id, COUNT(DISTINCT e.id) AS total')->groupBy('a.id')->pluck('total','course_id');
                foreach ($rows as &$r) $r['total'] = (int)($counts[$r['id']] ?? 0);
                unset($r);
            }
            if ($f['addon']) {
                $eligible = DB::table('activities')->whereIn('id',array_column($rows,'id'))->get(['id','addons']);
                $courseIds=[];
                foreach ($eligible as $course) {
                    $json = json_decode((string)($course->addons ?? ''), true);
                    if (is_array($json) && is_array($json['addon_ids'] ?? null) && in_array($f['addon'],$json['addon_ids'],false)) $courseIds[(int)$course->id]=true;
                }
                $rows = array_values(array_filter($rows,static fn($r)=>isset($courseIds[$r['id']])));
            }
            $note = 'Ediciones FINALIZADAS por curso, incluidos los cursos sin ediciones. Cada evento se cuenta una vez.';
        } elseif ($type === 'maps_frequency') {
            $q = ($f['user'] || $f['role'] || $f['status'])
                ? $this->scopedParticipants($f) : $this->scopedEvents($f);
            $q->whereNotNull('a.map_id');
            foreach ($q->selectRaw('a.map_id AS map_id, game_map.name AS label, COUNT(DISTINCT e.id) AS total')
                ->groupBy('a.map_id','game_map.name')->get() as $r) {
                $rows[] = $this->row((string) $r->label, (int) $r->total, null, (int) $r->map_id);
            }
            $note = 'Veces que se ha celebrado un evento en cada mapa. No cuenta cancelados ni futuros.';
        } elseif ($type === 'addons_frequency') {
            $namesQuery = DB::table('addons');
            if ($f['addons_active_only']) $namesQuery->where('active', true);
            $names = $namesQuery->pluck('name', 'id')->all();
            if ($f['addon']) $names = array_filter($names,static fn($name,$id)=>(int)$id===$f['addon'], ARRAY_FILTER_USE_BOTH);
            $counts = array_fill_keys(array_keys($names), 0);
            $q = ($f['user'] || $f['role'] || $f['status'])
                ? $this->scopedParticipants($f) : $this->scopedEvents($f);
            foreach ($q->whereRaw("UPPER(TRIM(es.name)) = 'FINALIZADO'")
                ->select('e.id AS event_id','a.addons')->distinct()->cursor() as $event) {
                $used = json_decode((string) ($event->addons ?? ''), true);
                $ids = is_array($used) ? ($used['addon_ids'] ?? []) : [];
                if (!is_array($ids)) continue;
                foreach (array_unique(array_filter($ids, 'is_scalar')) as $id) {
                    if (is_scalar($id) && isset($names[$id])) $counts[$id]++;
                }
            }
            foreach ($names as $id => $name) {
                if (!$f['addons_include_unused'] && !$counts[$id]) continue;
                $rows[] = $this->row((string) $name, (int) $counts[$id], null, (int) $id);
            }
            $note = 'Eventos finalizados que han utilizado cada addon del catálogo.';
            if ($f['addons_active_only']) $note .= ' Solo addons activos.';
            if ($f['addons_include_unused']) $note .= ' Se incluyen addons con 0 usos.';
        } elseif ($type === 'odin_player') {
            $metric = $f['odin_metric'];
            foreach (app(CommunityMetrics::class)->playerRows($metric, $f) as $r) {
                $rows[] = ['id'=>(int)$r['id'], 'label'=>(string)$r['label'], 'total'=>(float)$r['total'], 'url'=>$r['url']];
            }
            $note = 'Métrica ODIN: '.MetricCatalog::PLAYER[$metric][0].'. Solo grabaciones elegibles; los valores no registrados no se sustituyen por cero.';
        } elseif ($type === 'metopas') {
            $q = DB::table('metopa_user as mu')->join('users as u','u.id','=','mu.user_id')
                ->whereNull('mu.deleted_at')->whereNull('u.deleted_at')->whereNotNull('u.promo_id');
            if ($f['user']) $q->where('mu.user_id', $f['user']);
            if ($f['metopa']) $q->where('mu.metopa_id', $f['metopa']);
            if ($f['status']) $q->where('u.status_id', $f['status']);
            $this->metopaDates($q, $f);
            foreach ($q->selectRaw('u.id AS player_id, u.nick AS player_name, COUNT(DISTINCT mu.metopa_id) AS total')->groupBy('u.id','u.nick')->get() as $r) {
                $rows[] = $this->row((string)$r->player_name,(int)$r->total,route('users.show',['user'=>$r->player_name]),(int)$r->player_id);
            }
            $note = 'Metopas concedidas durante el periodo indicado; se excluyen concesiones eliminadas.';
        }
        if (in_array($type, ['shared_squads','event_list'], true)) {
            usort($rows, static fn($a,$b) => $f['sort'] === 'asc' ? strcmp($a['label'],$b['label']) : strcmp($b['label'],$a['label']));
        } else {
            usort($rows, static fn($a,$b) => ($f['sort'] === 'asc' ? $a['total'] <=> $b['total'] : $b['total'] <=> $a['total']) ?: strcmp($a['label'],$b['label']));
        }
        if ($type !== 'shared_squads' && $type !== 'event_list') $rows = array_slice($rows,0,$f['top']);
        $comparison = (string) ($raw['compare_period'] ?? '');
        if ($comparison !== '' && isset(self::PERIODS[$comparison]) && $comparison !== $f['period']) {
            $otherRaw = $raw;
            unset($otherRaw['compare_period']);
            $otherRaw['period'] = $comparison;
            $otherRows = $this->explore($otherRaw)['rows'];
            $byKey = [];
            foreach ($otherRows as $r) {
                $key = $r['id'] !== null ? 'id:'.$r['id'] : 'label:'.$r['label'];
                $byKey[$key] = $r;
            }
            foreach ($rows as &$r) {
                $key = $r['id'] !== null ? 'id:'.$r['id'] : 'label:'.$r['label'];
                $r['compare_total'] = (float) ($byKey[$key]['total'] ?? 0);
                unset($byKey[$key]);
            }
            unset($r);
            foreach ($byKey as $r) $rows[] = array_replace($r, ['total'=>0,'compare_total'=>(float)$r['total']]);
            $note .= ' Comparación: '.self::PERIODS[$f['period']].' frente a '.self::PERIODS[$comparison].'.';
        }
        $f['compare_period'] = $comparison;
        return ['rows'=>$rows,'description'=>$note,'filters'=>$f];
    }

    private function metopaDates(Builder $q, array $f): void
    {
        $today = CarbonImmutable::now();
        switch ($f['period']) {
            case '1m': $q->where('mu.assigned_at','>=',$today->subMonth()->startOfDay()); break;
            case '3m': $q->where('mu.assigned_at','>=',$today->subMonths(3)->startOfDay()); break;
            case '6m': $q->where('mu.assigned_at','>=',$today->subMonths(6)->startOfDay()); break;
            case '12m': $q->where('mu.assigned_at','>=',$today->subYear()->startOfDay()); break;
            case 'year': $q->where('mu.assigned_at','>=',$today->startOfYear()); break;
            case 'year_2024':
            case 'year_2025':
            case 'year_2026':
            case 'year_2027':
                $year = (int) substr($f['period'], 5);
                $q->whereBetween('mu.assigned_at', [sprintf('%04d-01-01 00:00:00', $year), sprintf('%04d-12-31 23:59:59', $year)]);
                break;
            case 'custom':
                if ($f['from']) $q->where('mu.assigned_at','>=',$f['from'].' 00:00:00');
                if ($f['to']) $q->where('mu.assigned_at','<=',$f['to'].' 23:59:59');
                break;
        }
        $q->where('mu.assigned_at','<=', now());
    }
}
