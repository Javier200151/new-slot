<?php

namespace App\Services\Statistics;

use App\Models\StatisticBadge;
use App\Services\PublicStatisticsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Read-only administrator audit. Rankings remain authoritative; this explains their sources. */
final class BadgeEvidenceService extends PublicStatisticsService
{
    private function operations(Builder $query): Builder
    {
        return $query->where('atype.oficial', true)
            ->whereRaw("UPPER(TRIM(atype.name)) IN ('OPERACION', 'OPERACIÓN')");
    }

    private function completed(Builder $query): Builder
    {
        return $query->whereRaw("UPPER(TRIM(es.name)) = 'FINALIZADO'");
    }

    private function attendees(Builder $query, int $userId): Builder
    {
        return $query->joinSub($this->assignments(), 'audit_part', fn ($j) => $j->on('audit_part.event_id', '=', 'e.id'))
            ->where('audit_part.user_id', $userId);
    }

    /** Players with actual metric data, including meaningful zero-valued measurements. */
    public function auditUsers(StatisticBadge $badge): array
    {
        return collect(app(CommunityMetrics::class)->playerRows($badge->metric, BadgeService::badgeFilters($badge)))
            ->filter(fn ($row) => $row['total'] != 0 || $row['events'] > 0 || $row['samples'] > 0)
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)
            ->pluck('label', 'id')->all();
    }

    /** @return array{label:string,total:float,events:int,entries:array,message:string,more:bool} */
    public function report(StatisticBadge $badge, int $userId): array
    {
        $filters = BadgeService::badgeFilters($badge);
        $filters['user'] = $userId;
        $rank = app(CommunityMetrics::class)->playerRows($badge->metric, $filters);
        $current = collect($rank)->firstWhere('id', $userId);
        $result = [
            'label' => (string) DB::table('users')->where('id', $userId)->value('nick'),
            'total' => (float) ($current['total'] ?? 0),
            'events' => (int) ($current['events'] ?? 0),
            'entries' => [], 'message' => '', 'more' => false,
        ];
        if (!$result['label']) {
            $result['message'] = 'El jugador ya no está disponible.';
            return $result;
        }
        $kind = MetricCatalog::PLAYER[$badge->metric][2] ?? 'pending';
        if ($kind === 'pending') {
            $result['message'] = 'Esta métrica todavía no tiene telemetría verificable.';
            return $result;
        }
        $entries = $kind === 'odin'
            ? $this->odinEntries($badge->metric, $userId, $filters)
            : $this->webEntries($badge->metric, $userId, $filters);
        // Resolve human counterpart identities in one query; never emit unidentified player details.
        $ids = [];
        foreach ($entries as $entry) foreach ($entry['proof'] as $proof) {
            if (!empty($proof['related_user'])) $ids[(int)$proof['related_user']] = true;
        }
        $names = $ids ? DB::table('users')->whereIn('id', array_keys($ids))->pluck('nick','id')->all() : [];
        foreach ($entries as &$entry) foreach ($entry['proof'] as &$proof) {
            if (!empty($proof['related_user'])) $proof['related_nick'] = $names[(int)$proof['related_user']] ?? 'Jugador no disponible';
        }
        unset($entry,$proof);
        $result['more'] = count($entries) > 400;
        $result['entries'] = array_slice($entries, 0, 400);
        if ($result['more']) $result['message'] = 'Se muestran las primeras 400 actividades; limita los filtros de la insignia para revisar el resto.';
        elseif (!$entries) $result['message'] = 'No hay actividades que aporten puntos verificables con los filtros guardados.';
        return $result;
    }

    private static function eventRow(object $row, string $source, float $value, string $reason, array $proof = []): array
    {
        return [
            'event_id' => (int) $row->event_id,
            'activity' => (string) ($row->activity_name ?? 'Actividad'),
            'date' => (string) $row->date,
            'source' => $source,
            'value' => $value,
            'reason' => $reason,
            'proof' => $proof,
            'recording_id' => $row->recording_id ?? null,
            'revision_id' => $row->revision_id ?? null,
        ];
    }

    private function webEntries(string $metric, int $uid, array $filters): array
    {
        $base = $this->events($this->normalized($filters));
        $ops = $this->operations(clone $base);
        $base = in_array($metric, ['operations','courses_taught','students_slots','best_streak',
            'current_streak','last_minute_signups','urgent_withdrawals','edited_missions'], true)
            ? $base : $this->completed($base);
        $operationBase = $this->operations(clone $base);
        $select = ['e.id as event_id','e.date','a.name as activity_name'];
        if ($metric === 'edited_missions') {
            $seen = []; $result = [];
            foreach ((clone $operationBase)->where('a.editor_id',$uid)
                ->select(array_merge($select,['a.id as activity_id']))->orderBy('e.date')->cursor() as $row) {
                if (isset($seen[(int)$row->activity_id])) continue;
                $seen[(int)$row->activity_id] = true;
                $result[] = self::eventRow($row,'WEB',1,'Figura como editor de esta misión distinta (actividad '.$row->activity_id.').');
            }
            return $result;
        }
        if (in_array($metric, ['courses_taught','students_slots'], true)) {
            $slot = $metric === 'courses_taught' ? 'INSTRUCTOR' : 'ALUMNO';
            return $this->attendees(clone $base, $uid)
                ->join('slot_types as audit_slot_type', 'audit_slot_type.id', '=', 'audit_part.slot_type_id')
                ->whereRaw('UPPER(TRIM(audit_slot_type.name)) = ?', [$slot])
                ->select($select)->distinct()->orderBy('e.date')->get()
                ->map(fn($e) => self::eventRow($e,'ORBAT',1,'Actualmente ocupa un slot de tipo '.$slot.'.'))->all();
        }
        if ($metric === 'operations' || $metric === 'courses_attended') {
            $q = $metric === 'operations' ? clone $base : (clone $base)->whereRaw("UPPER(TRIM(atype.name)) = 'CURSO'");
            return $this->attendees($q,$uid)->select($select)->distinct()->orderBy('e.date')->get()
                ->map(fn($e) => self::eventRow($e,'ORBAT',1,'Inscripción vigente en esta actividad.'))->all();
        }
        if ($metric === 'last_minute_signups' || $metric === 'urgent_withdrawals') {
            $signed = $this->attendees(clone $operationBase, $uid)->select('e.id')->distinct()->pluck('e.id')->all();
            $set = array_fill_keys(array_map('intval',$signed),true);
            $q = (clone $operationBase)->join('event_slot_history as audit_history','audit_history.event_id','=','e.id')
                ->leftJoin('users as audit_actor','audit_actor.id','=','audit_history.changed_by_user_id')
                ->where('audit_history.user_id',$uid)
                ->select(array_merge($select,[
                    'audit_history.created_at as movement_at','audit_history.changed_by_user_id as actor',
                    'audit_history.from_slot_key','audit_history.to_slot_key','audit_history.action','audit_actor.nick as actor_name',
                ]))->orderBy('e.date')->orderBy('audit_history.created_at');
            $q = $metric === 'last_minute_signups'
                ? $q->where('audit_history.action','assigned')->whereNull('audit_history.from_slot_key')
                    ->whereNotNull('audit_history.to_slot_key')->whereColumn('audit_history.changed_by_user_id','audit_history.user_id')
                : $q->where('audit_history.action','unassigned')->whereNotNull('audit_history.from_slot_key');
            $result = [];
            foreach ($q->cursor() as $row) {
                $eventId = (int) $row->event_id;
                if ($metric === 'last_minute_signups' && !isset($set[$eventId])) continue;
                if ($metric === 'urgent_withdrawals' && isset($set[$eventId])) continue;
                $start = CarbonImmutable::parse($row->date, 'Europe/Madrid');
                $when = CarbonImmutable::parse($row->movement_at, config('app.timezone'))->setTimezone('Europe/Madrid');
                if ($metric === 'last_minute_signups') {
                    if ($when->lt($start->subMinutes(30))) continue;
                } elseif (!CommunityMetrics::isUrgentWithdrawal((string) $row->date, (string) $row->movement_at)) {
                    continue;
                }
                $reason = $metric === 'last_minute_signups'
                    ? 'Inscripción realizada por el propio jugador desde 30 minutos antes del inicio.'
                    : 'Desapunte entre 2 horas antes y 24 horas después del inicio. No está actualmente inscrito.';
                $result[$eventId] ??= self::eventRow($row,'HISTORIAL ORBAT',1,$reason,[
                    ['t'=>null,'detail'=>'Movimiento: '.$row->action.' · '.$when->format('d/m/Y H:i:s')
                        .' (Madrid) · realizado por '.($row->actor_name ?? 'usuario no identificado')],
                ]);
            }
            return array_values($result);
        }
        if (in_array($metric,['best_streak','current_streak'],true)) {
            $events = [];
            foreach ((clone $operationBase)->select($select)->orderBy('e.date')->get() as $e) {
                $events[(int)$e->event_id] = [
                    'id'=>(int)$e->event_id,'date'=>(string)$e->date,'activity'=>$e->activity_name,'users'=>[],
                ];
            }
            foreach ($this->attendees(clone $operationBase,$uid)->select('e.id as event_id')->distinct()->get() as $participant) {
                if (isset($events[(int)$participant->event_id])) $events[(int)$participant->event_id]['users'][] = $uid;
            }
            $period = BadgeWeekStreak::calculate(array_values($events))[$uid] ?? null;
            if (!$period || !$period['best']) return [];
            // Select the identical Tuesday/Friday-or-replacement pair as BadgeWeekStreak.
            // Do not attribute extra unrelated events from the same week.
            $from = (string)($period['from'] ?? ''); $to = (string)($period['to'] ?? '');
            $weeks = [];
            foreach ($events as $e) {
                $week = CarbonImmutable::parse($e['date'],'Europe/Madrid')->startOfWeek()->toDateString();
                $weeks[$week][] = $e + ['_day'=>CarbonImmutable::parse($e['date'],'Europe/Madrid')->dayOfWeekIso];
            }
            $result = [];
            foreach ($weeks as $weekEvents) {
                usort($weekEvents, fn($a,$b)=>strcmp($a['date'],$b['date']) ?: ($a['id']<=>$b['id']));
                $tuesday = collect($weekEvents)->first(fn($e)=>$e['_day']===2);
                $friday = collect($weekEvents)->first(fn($e)=>$e['_day']===5 && $e['id']!==($tuesday['id']??null));
                if ($tuesday === null) $tuesday = collect($weekEvents)->first(fn($e)=>$e['id']!==($friday['id']??null)
                    && ($friday===null || substr($e['date'],0,10)!==substr($friday['date'],0,10)));
                if ($friday === null) $friday = collect(array_reverse($weekEvents))->first(fn($e)=>$e['id']!==($tuesday['id']??null)
                    && ($tuesday===null || substr($e['date'],0,10)!==substr($tuesday['date'],0,10)));
                if (!$tuesday || !$friday || $tuesday['id']===$friday['id']
                    || substr($tuesday['date'],0,10)===substr($friday['date'],0,10)
                    || !in_array($uid,$tuesday['users'],true) || !in_array($uid,$friday['users'],true)) continue;
                $start = min($tuesday['date'],$friday['date']); $finish = max($tuesday['date'],$friday['date']);
                if ($start < $from || $finish > $to) continue;
                $row = (object) ['event_id'=>$tuesday['id'],'date'=>$start,
                    'activity_name'=>$tuesday['activity'].' + '.$friday['activity']];
                $result[] = self::eventRow($row,'ORBAT',1,'Semana completa: ambas actividades oficiales (o sustitutas) registradas en ORBAT.',[
                    ['t'=>null,'detail'=>$tuesday['activity'].' · '.CarbonImmutable::parse($tuesday['date'])->format('d/m/Y H:i')],
                    ['t'=>null,'detail'=>$friday['activity'].' · '.CarbonImmutable::parse($friday['date'])->format('d/m/Y H:i')],
                ]);
            }
            return $result;
        }
        return [];
    }

    private function odinEntries(string $metric, int $uid, array $filters): array
    {
        if (!Schema::hasTable('odin_statistics_players')) return [];
        $q = $this->operations($this->events($this->normalized($filters)));
        if ($metric !== 'hours') $this->completed($q);
        $q = $q->join('odin_statistics_sessions as audit_session','audit_session.event_id','=','e.id')
            ->joinSub(app(OdinStatisticsStore::class)->candidates(),'audit_candidate',fn($j) => $j
                ->on('audit_candidate.recording_id','=','audit_session.recording_id')
                ->on('audit_candidate.revision_id','=','audit_session.revision_id')
                ->on('audit_candidate.event_id','=','audit_session.event_id'));
        $select = ['e.id as event_id','e.date','a.name as activity_name',
            'audit_session.recording_id','audit_session.revision_id','audit_session.duration_seconds'];
        if ($metric === 'hours') {
            $eventIds = $this->attendees($this->operations($this->events($this->normalized($filters))),$uid)
                ->select('e.id')->distinct()->pluck('e.id')->all();
            return $q->where('audit_session.closed',true)->whereIn('e.id',$eventIds)->select($select)
                ->orderBy('e.date')->get()->map(fn($r)=>self::eventRow($r,'ODIN + ORBAT',(float)$r->duration_seconds/3600,
                    'Duración de la grabación cerrada, asignada a los inscritos actuales: '.sprintf('%02d:%02d:%02d', intdiv((int)$r->duration_seconds,3600),intdiv((int)$r->duration_seconds%3600,60),(int)$r->duration_seconds%60).'.'))->all();
        }
        $q->join('odin_statistics_players as audit_player','audit_player.recording_id','=','audit_session.recording_id')
            ->where('audit_player.user_id',$uid)->addSelect(array_merge($select,['audit_player.metrics']));
        if (Schema::hasColumn('odin_statistics_players','evidence')) $q->addSelect('audit_player.evidence');
        $rows=[];
        foreach ($q->orderBy('e.date')->cursor() as $r) {
            $metrics=json_decode((string)$r->metrics,true);
            if (!is_array($metrics)) continue;
            $key=match($metric){
                'unconscious_avg','no_unconscious_streak','no_unconscious_pct','no_unconscious'=>'unconscious',
                'at_accuracy'=>'at_hits','aa_accuracy'=>'aa_hits',
                'walk_km','walk_avg'=>'walk_m',
                'unconscious_minutes','unconscious_avg_minutes','unconscious_max_minutes'=>'unconscious_seconds',
                default=>$metric,
            };
            if (!array_key_exists($key,$metrics)) continue;
            if (in_array($metric,['no_unconscious_streak','no_unconscious_pct','no_unconscious'],true)
                && (!(bool)($metrics['full_coverage']??false) || !(bool)$r->duration_seconds)) continue;
            $value=(float)$metrics[$key];
            if ($metric==='walk_km') $value/=1000;
            if (in_array($metric,['unconscious_minutes','unconscious_avg_minutes','unconscious_max_minutes'],true))$value/=60;
            if ($metric==='at_accuracy') $value=($metrics['at_resolved']??0)>0 ? 100*(float)($metrics['at_hits']??0)/(float)$metrics['at_resolved'] : 0;
            if ($metric==='aa_accuracy') $value=($metrics['aa_resolved']??0)>0 ? 100*(float)($metrics['aa_hits']??0)/(float)$metrics['aa_resolved'] : 0;
            if ($metric==='unconscious_avg') $value=(float)$metrics['unconscious'];
            if (in_array($metric,['no_unconscious_streak','no_unconscious_pct','no_unconscious'],true))$value=$value===0.0?1:0;
            $proof=[];$stored=json_decode((string)($r->evidence??''),true);
            if (is_array($stored)) {
                $proof=$stored['items'][$key]??[];
                if ($metric==='at_accuracy') $proof=array_merge($stored['items']['at_launches']??[],$stored['items']['at_hits']??[]);
                if ($metric==='aa_accuracy') $proof=array_merge($stored['items']['aa_launches']??[],$stored['items']['aa_hits']??[]);
                usort($proof,fn($a,$b)=>($a['t']??0)<=>($b['t']??0));
                if (!empty($stored['truncated'][$key])) $proof[]=['t'=>null,'detail'=>'Detalle truncado por seguridad: máximo 500 entradas por métrica.'];
            }
            $reason = match($metric) {
                'at_accuracy'=>'Impactos AT '.($metrics['at_hits']??0).' / disparos evaluables '.($metrics['at_resolved']??0).'. La precisión se agrega ponderando los lanzamientos.',
                'aa_accuracy'=>'Impactos antiaéreos '.($metrics['aa_hits']??0).' / disparos evaluables '.($metrics['aa_resolved']??0).'.',
                'unconscious_avg'=>'Inconsciencias '.($metrics['unconscious']??0).' en esta grabación; el promedio requiere tres o más grabaciones.',
                'no_unconscious_streak'=>'Grabación sin inconsciencias: '.($value>0?'sí':'no').'. El récord se calcula sobre operativos participados.',
                default=>'Datos extraídos de la revisión ODIN indicada; valores estimados cuando procede.',
            };
            if (!$proof && $value>0 && $metric!=='no_unconscious_streak') $reason .= ' El detalle por minuto requiere recalcular esta actividad con el algoritmo nuevo.';
            $rows[]=self::eventRow($r,'ODIN',$value,$reason,is_array($proof)?$proof:[]);
        }
        return $rows;
    }
}
