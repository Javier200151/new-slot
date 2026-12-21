<?php

namespace App\Services\Statistics;

use App\Services\PublicStatisticsService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CommunityMetrics extends PublicStatisticsService
{
    private array $odinGrouped = [];

    public function clearOdinCache(): void
    {
        $this->odinGrouped = [];
    }

    /** All ODIN rankings share the same eligibility as extraction and cache maintenance. */
    private function odinSessions(Builder $query): Builder
    {
        return $query->join('odin_statistics_sessions as s','s.event_id','=','e.id')
            ->joinSub(app(OdinStatisticsStore::class)->candidates(),'eligible_odin',fn($j)=>$j
                ->on('eligible_odin.recording_id','=','s.recording_id')
                ->on('eligible_odin.revision_id','=','s.revision_id')
                ->on('eligible_odin.event_id','=','s.event_id'));
    }
    private function completed(array $filters): Builder
    {
        return $this->events($this->normalized($filters))->whereRaw("UPPER(TRIM(es.name)) = 'FINALIZADO'");
    }

    private function operations(Builder $query): Builder
    {
        return $query->where('atype.oficial', true)->whereRaw("UPPER(TRIM(atype.name)) IN ('OPERACION', 'OPERACIÓN')");
    }

    private function courses(Builder $query): Builder
    {
        return $query->whereRaw("UPPER(TRIM(atype.name)) = 'CURSO'");
    }

    /** One row per registered participant/event; does not claim presence in-game. */
    private function participants(Builder $events): Builder
    {
        return $events->joinSub($this->assignments(), 'part', fn ($j) => $j->on('part.event_id','=','e.id'))
            ->join('users as u','u.id','=','part.user_id')->whereNull('u.deleted_at')->whereNotNull('u.promo_id');
    }

    public static function isStreakDay(string $date): bool
    {
        return in_array(CarbonImmutable::parse($date, 'Europe/Madrid')->dayOfWeekIso, [2,5], true);
    }

    /** Compatibility helper for old callers; one valid week needs two distinct dates. */
    public static function streaks(array $days): array
    {
        $events=[];$id=1;
        foreach ($days as $date=>$users) {
            $events[]=['id'=>$id++,'date'=>$date,'users'=>array_map('intval',$users)];
        }
        $rows=[];
        foreach (BadgeWeekStreak::calculate($events) as $uid=>$r)
            $rows[$uid]=['current'=>$r['current'],'best'=>$r['best']];
        return $rows;
    }

    /** Source-aware rows: unavailable telemetry is absent, never zero-filled. */
    public function playerRows(string $metric, array $filters = []): array
    {
        if(!Schema::hasTable('statistic_badges')) return [];
        $definition = MetricCatalog::PLAYER[$metric] ?? null;
        if (!$definition || $definition[2] === 'pending') return [];
        $filters = $this->normalized($filters + ['period'=>'all']);
        $membersQuery = DB::table('users')->whereNull('deleted_at')->whereNotNull('promo_id');
        if (($filters['status'] ?? 0) > 0) {
            $membersQuery->where('status_id', $filters['status']);
        }
        $members = $membersQuery->pluck('nick','id')->all();
        $values = $definition[2] === 'odin' ? $this->odinValues($metric,$filters) : $this->webValues($metric,$filters);
        $rows = [];
        foreach ($values as $id => $r) {
            if (!isset($members[$id]) || ($filters['user'] && $id !== $filters['user'])) continue;
            $rows[] = ['id'=>(int)$id,'label'=>$members[$id],'total'=>round((float)$r[0],4),'events'=>(int)$r[1],
                'samples'=>(int)($r[2] ?? $r[1]),'url'=>route('users.show',['user'=>$members[$id]]),
                'period_from'=>$r[3] ?? null,'period_to'=>$r[4] ?? null,'in_progress'=>(bool)($r[5] ?? false)];
        }
        return $rows;
    }

    /** From 30 minutes before start through 24 hours after start, inclusive. */
    public static function isLastMinuteSignup(string $eventDate, string $createdAt): bool
    {
        $start = CarbonImmutable::parse($eventDate, 'Europe/Madrid');
        $when = CarbonImmutable::parse($createdAt, config('app.timezone'))->setTimezone('Europe/Madrid');

        return $when->greaterThanOrEqualTo($start->subMinutes(30))
            && $when->lessThanOrEqualTo($start->addHours(24));
    }

    /**
     * An ORBAT withdrawal counts only from 2h before start until 24h after start.
     * This cap prevents later migrations and historical cleanups from creating points.
     * Event dates are Madrid local time; movement timestamps use the app/DB timezone.
     */
    public static function isUrgentWithdrawal(string $eventDate, string $movementAt): bool
    {
        $start = CarbonImmutable::parse($eventDate, 'Europe/Madrid');
        $when = CarbonImmutable::parse($movementAt, config('app.timezone'))->setTimezone('Europe/Madrid');

        return $when->greaterThanOrEqualTo($start->subHours(2))
            && $when->lessThanOrEqualTo($start->addHours(24));
    }

    /** Keep the full addon catalogue, including names with no qualifying use. */
    public static function addonCountsIncludingUnused(array $names, array $counts): array
    {
        $rows = [];
        foreach ($names as $name) {
            $rows[(string) $name] = (int) ($counts[(string) $name] ?? 0);
        }
        return $rows;
    }

    private function webValues(string $metric, array $filters): array
    {
        // ORBAT-derived badges follow the current event state, including events
        // that have started but have not yet been marked FINALIZADO.
        $webLiveMetrics = ['operations','courses_taught','students_slots','current_streak',
            'best_streak','last_minute_signups','urgent_withdrawals','edited_missions'];
        $events = in_array($metric,$webLiveMetrics,true) ? $this->events($filters) : $this->completed($filters);
        $ops = $this->operations(clone $events);
        if (in_array($metric,['current_streak','best_streak'],true)) {
            $weeks = [];
            foreach ((clone $ops)->select('e.id','e.date')->orderBy('e.date')->get() as $event) {
                $weeks[(int)$event->id] = ['id'=>(int)$event->id,'date'=>(string)$event->date,'users'=>[]];
            }
            foreach ($this->participants(clone $ops)->select('e.id','part.user_id')->distinct()->get() as $row) {
                if (isset($weeks[(int)$row->id])) $weeks[(int)$row->id]['users'][] = (int)$row->user_id;
            }
            $rows = [];
            foreach (BadgeWeekStreak::calculate(array_values($weeks)) as $uid=>$r) {
                $rows[$uid] = [$r[$metric === 'current_streak' ? 'current' : 'best'], $r['events'], $r['events'],
                    $r['from'], $r['to'], $r['active']];
            }
            return $rows;
        }
        if ($metric === 'last_minute_signups') {
            $active = [];
            foreach ($this->participants(clone $ops)->select('e.id','part.user_id')->distinct()->get() as $p)
                $active[(int)$p->user_id][(int)$p->id] = true;
            $q = (clone $ops)->join('event_slot_history as h','h.event_id','=','e.id')
                ->where('h.action','assigned')->whereNotNull('h.user_id')->whereNotNull('h.to_slot_key')
                ->whereNull('h.from_slot_key')
                ->select('e.id as event_id','e.date','h.user_id','h.created_at');
            $counted = [];
            foreach ($q->cursor() as $row) {
                if (isset($active[(int)$row->user_id][(int)$row->event_id]) &&
                    self::isLastMinuteSignup((string)$row->date, (string)$row->created_at))
                    $counted[(int)$row->user_id][(int)$row->event_id] = true;
            }
            $result = [];
            foreach ($counted as $uid=>$eventsForUser) {
                $n=count($eventsForUser);$result[$uid]=[$n,$n,$n];
            }
            return $result;
        }
        if ($metric === 'edited_missions') {
            return $ops->whereNotNull('a.editor_id')
                ->selectRaw('a.editor_id AS uid, COUNT(DISTINCT a.id) AS total, COUNT(DISTINCT e.id) AS events')
                ->groupBy('a.editor_id')->get()->mapWithKeys(fn($r)=>[$r->uid=>[$r->total,$r->events]])->all();
        }
        if ($metric === 'courses_taught') {
            // Any eligible activity with an Instructor slot counts, regardless of type.
            // Use current ORBAT assignments (with the existing historical fallback).
            $counts = $this->participants(clone $events)
                ->join('slot_types as instructor_type','instructor_type.id','=','part.slot_type_id')
                ->whereRaw("UPPER(TRIM(instructor_type.name)) = 'INSTRUCTOR'")
                ->selectRaw('part.user_id AS uid, COUNT(DISTINCT e.id) AS total')
                ->groupBy('part.user_id')->pluck('total','uid')->all();
            return array_map(fn($n)=>[$n,$n],$counts);
        }
        $participationSource = match ($metric) {
            'courses_attended' => $this->courses(clone $events),
            'students_slots', 'operations' => clone $events,
            default => clone $ops,
        };
        $participations = $this->participants($participationSource)
            ->selectRaw('part.user_id AS uid, COUNT(DISTINCT e.id) AS total')->groupBy('part.user_id')->pluck('total','uid')->all();
        if ($metric === 'students_slots') {
            $counts = $this->participants(clone $events)
                ->join('slot_types as student_type','student_type.id','=','part.slot_type_id')
                ->whereRaw("UPPER(TRIM(student_type.name)) = 'ALUMNO'")
                ->selectRaw('part.user_id AS uid, COUNT(DISTINCT e.id) AS total')
                ->groupBy('part.user_id')->pluck('total','uid')->all();
            return array_map(fn($n)=>[$n,$n],$counts);
        }
        if (in_array($metric,['operations','courses_attended'],true)) {
            return array_map(fn($n)=>[$n,$n],$participations);
        }
        if ($metric === 'urgent_withdrawals') {
            // Final absence is authoritative: a later re-enrolment removes the point.
            $assigned = [];
            foreach ($this->participants(clone $ops)->select('e.id','part.user_id')->distinct()->get() as $p)
                $assigned[(int)$p->user_id][(int)$p->id] = true;
            $q = (clone $ops)->join('event_slot_history as h','h.event_id','=','e.id')
                ->where('h.action','unassigned')->whereNotNull('h.from_slot_key')->whereNotNull('h.user_id')
                ->select('e.id as event_id','e.date','h.user_id','h.created_at')->cursor();
            $counted = [];
            foreach ($q as $r) {
                if (isset($assigned[(int)$r->user_id][(int)$r->event_id])) continue;
                if (self::isUrgentWithdrawal((string) $r->date, (string) $r->created_at))
                    $counted[(int)$r->user_id][(int)$r->event_id] = true;
            }
            $rows=[];
            foreach ($counted as $uid=>$items) {$n=count($items);$rows[$uid]=[$n,$n,$n];}
            return $rows;
        }
        // Count one actual withdrawal per person/event; distinguish voluntary and administrative.
        if (!in_array($metric,['withdrawals','late_withdrawals','urgent_withdrawals','withdrawal_rate','slot_moves'],true)) return [];
        $changes = (clone $ops)->join('event_slot_history as h','h.event_id','=','e.id')
            ->whereNotNull('h.user_id')->whereNotNull('h.from_slot_key')
            ->whereIn('h.action',$metric==='slot_moves'?['moved']:['unassigned'])
            ->when($metric!=='slot_moves',fn($q)=>$q->whereColumn('h.changed_by_user_id','h.user_id'))
            ->select('e.id as event_id','e.date','h.user_id','h.created_at','h.action','h.to_slot_key')->get();
        $counts = []; $inscriptions = [];
        if ($metric === 'withdrawal_rate') {
            foreach ($this->participants(clone $ops)->select('e.id','part.user_id')->distinct()->get() as $p) $inscriptions[$p->user_id][$p->id]=true;
            foreach ((clone $ops)->join('event_slot_history as h','h.event_id','=','e.id')->whereNotNull('h.user_id')->whereNotNull('h.to_slot_key')->whereIn('h.action',['assigned','moved'])->select('e.id','h.user_id')->distinct()->get() as $p) $inscriptions[$p->user_id][$p->id]=true;
        }
        foreach ($changes as $r) {
            $date = CarbonImmutable::parse($r->date,'Europe/Madrid');
            $when = CarbonImmutable::parse($r->created_at,config('app.timezone'))->setTimezone('Europe/Madrid');
            if ($metric==='slot_moves') {
                if (!$r->to_slot_key) continue;
                $counts[$r->user_id][] = true; continue;
            }
            if ($when->greaterThanOrEqualTo($date)) continue;
            if ($metric==='late_withdrawals' && $when->toDateString()!==$date->toDateString()) continue;
            if ($metric==='urgent_withdrawals' && $when->lessThan($date->subHours(2))) continue;
            $counts[$r->user_id][$r->event_id] = true;
            if ($metric==='withdrawal_rate') $inscriptions[$r->user_id][$r->event_id]=true;
        }
        $rows=[];
        foreach ($counts as $id=>$list) {
            $den=$metric==='withdrawal_rate'?count($inscriptions[$id]??[]):max(count($list),(int)($participations[$id]??0));
            $rows[$id]=[$metric==='withdrawal_rate' && $den ? count($list)*100/$den : count($list),$den];
        }
        return $rows;
    }

    private function odinValues(string $metric,array $filters): array
    {
        if ($metric === 'hours') return $this->recordedOrbatHours($filters);
        if ($metric === 'no_unconscious_streak') return $this->unconsciousRuns($filters);
        if (!Schema::hasTable('odin_statistics_players')) return [];
        $q = $this->odinSessions($this->operations($this->completed($filters)))
            ->join('odin_statistics_players as odin_player','odin_player.recording_id','=','s.recording_id')
            ->whereNotNull('odin_player.user_id')
            ->when($filters['user'],fn($query)=>$query->where('odin_player.user_id',$filters['user']))
            ->select('e.id as event_id','s.closed','odin_player.user_id','odin_player.metrics');
        $cacheKey=hash('sha256',json_encode($filters,JSON_THROW_ON_ERROR));
        $group=$this->odinGrouped[$cacheKey]??null;
        if($group===null){
        $group=[];
        foreach ($q->cursor() as $row) {
            $data=json_decode($row->metrics,true);
            if (!is_array($data)) continue;
            $uid=(int)$row->user_id;
            foreach ($data as $key=>$v) {
                if (!is_numeric($v)) continue;
                $bucket=&$group[$uid][$row->event_id];
                if ($key==='unconscious_max_seconds') $bucket[$key]=max($bucket[$key]??0,(float)$v);
                else $bucket[$key]=($bucket[$key]??0)+(float)$v;
                unset($bucket);
            }
            // Rankings "sin" require full recordings; partial sessions never qualify.
            if (!$row->closed || empty($data['full_coverage'])) $group[$uid][$row->event_id]['incomplete']=1;
        }
        $this->odinGrouped[$cacheKey]=$group;
        }
        $result=[];
        foreach ($group as $id=>$events) {
            $sum=[];$covered=[];$eligible=0;$clean=0;$noFriendly=0;$friendlyEligible=0;$max=0;
            foreach ($events as $data) {
                foreach ($data as $key=>$v) { $sum[$key]=($sum[$key]??0)+$v; $covered[$key]=($covered[$key]??0)+1; }
                $max=max($max,$data['unconscious_max_seconds']??0);
                if (empty($data['incomplete']) && array_key_exists('unconscious',$data)) {
                    ++$eligible;if ($data['unconscious']==0) ++$clean;
                }
                if (empty($data['incomplete']) && array_key_exists('friendly_hits',$data)) { ++$friendlyEligible; if($data['friendly_hits']==0) ++$noFriendly; }
            }
            $key=match($metric){
                'hours','hours_avg'=>'seconds','walk_km','walk_avg'=>'walk_m',
                'unconscious_avg'=>'unconscious','deaths_avg'=>'deaths','friendly_avg'=>'friendly_hits',
                'friendly_received_avg'=>'friendly_received','wounds_avg'=>'wounds',
                'unconscious_minutes','unconscious_avg_minutes'=>'unconscious_seconds',
                'unconscious_max_minutes'=>'unconscious_max_seconds','at_accuracy'=>'at_resolved','aa_accuracy'=>'aa_resolved',
                'no_unconscious','no_unconscious_pct'=>'unconscious','no_friendly'=>'friendly_hits',default=>$metric,
            };
            if (!isset($covered[$key])) continue;
            $n=$covered[$key]; $v=$sum[$key];$samples=$n;
            switch($metric) {
                case 'hours':$v/=3600;break;
                case 'hours_avg':$v/=3600*$n;break;
                case 'walk_km':$v/=1000;break;
                case 'walk_avg':$v/=1000*$n;break;
                case 'unconscious_avg':if ($n < 3) continue 2; $v/=$n;break;
                case 'deaths_avg':case 'friendly_avg':case 'friendly_received_avg':case 'wounds_avg':$v/=$n;break;
                case 'unconscious_minutes':$v/=60;break;
                case 'unconscious_avg_minutes':if(empty($sum['unconscious']))continue 2;$v/=60*$sum['unconscious'];break;
                case 'unconscious_max_minutes':$v=$max/60;break;
                case 'no_unconscious':case 'no_unconscious_pct':if(!$eligible)continue 2;$n=$eligible;$v=$metric==='no_unconscious'?$clean:100*$clean/$eligible;break;
                case 'no_friendly':if(!$friendlyEligible)continue 2;$v=$noFriendly;$n=$friendlyEligible;break;
                case 'at_accuracy':$samples=(int)$v;if(!$samples || !isset($sum['at_hits']))continue 2;$v=100*$sum['at_hits']/$samples;break;
                case 'aa_accuracy':$samples=(int)$v;if(!$samples || !isset($sum['aa_hits']))continue 2;$v=100*$sum['aa_hits']/$samples;break;
                case 'heli_destroyed':$samples=(int)$v;break;
            }
            $result[$id]=[$v,$n,$samples];
        }
        return $result;
    }

    public function currentMemberIdsForEvent(int $eventId): array
    {
        return $this->assignments()->where('event_id',$eventId)->distinct()->pluck('user_id')
            ->map(static fn($id)=>(int)$id)->all();
    }

    /** ODIN supplies duration, while CURRENT ORBAT assignments define who receives the time. */
    private function recordedOrbatHours(array $filters): array
    {
        if (!Schema::hasTable('odin_statistics_sessions')) return [];
        $durations = $this->odinSessions($this->operations($this->events($filters)))
            ->where('s.closed', true)
            ->selectRaw('e.id AS event_id, SUM(s.duration_seconds) AS seconds')
            ->groupBy('e.id')->pluck('seconds','event_id')->all();
        if (!$durations) return [];
        $result = [];
        foreach ($this->participants($this->operations($this->events($filters)))
            ->whereIn('e.id',array_keys($durations))
            ->select('e.id AS event_id','part.user_id')->distinct()->cursor() as $p) {
            $id=(int)$p->user_id;
            $result[$id] ??= [0.0,0,0];
            $result[$id][0] += (float)$durations[(int)$p->event_id]/3600;
            ++$result[$id][1];++$result[$id][2];
        }
        return $result;
    }

    /** The streak advances only on the next recorded operation the player participates in. */
    private function unconsciousRuns(array $filters): array
    {
        if (!Schema::hasTable('odin_statistics_players')) return [];
        $q = $this->odinSessions($this->operations($this->completed($filters)))
            ->join('odin_statistics_players as streak_player','streak_player.recording_id','=','s.recording_id')
            ->whereNotNull('streak_player.user_id')
            ->select('e.id AS event_id','e.date','s.closed','streak_player.user_id','streak_player.metrics')
            ->orderBy('e.date')->orderBy('e.id');
        $events=[];
        foreach ($q->cursor() as $r) {
            $m=json_decode($r->metrics,true);
            if (!is_array($m) || !array_key_exists('unconscious',$m)) continue;
            $uid=(int)$r->user_id;$eid=(int)$r->event_id;
            $events[$uid][$eid] ??= ['date'=>(string)$r->date,'unconscious'=>0,'valid'=>true];
            $events[$uid][$eid]['unconscious'] += (int)$m['unconscious'];
            if (!$r->closed || empty($m['full_coverage'])) $events[$uid][$eid]['valid']=false;
        }
        $result=[];
        foreach ($events as $uid=>$eventsForUser) {
            uasort($eventsForUser,static fn ($a,$b)=>strcmp($a['date'],$b['date']));
            $current=0;$best=0;$eligible=0;
            foreach ($eventsForUser as $ev) {
                if (!$ev['valid']) continue; // Missing proof cannot imply a clean run.
                ++$eligible;
                if ($ev['unconscious'] > 0) $current=0;
                else $best=max($best,++$current);
            }
            if ($eligible) $result[$uid]=[$best,$eligible,$eligible];
        }
        return $result;
    }

    public function generalRows(string $metric,array $filters): array
    {
        $events=$this->completed($filters);$rows=[];
        switch($metric) {
            case 'addons':
                $names = DB::table('addons')->pluck('name', 'id')->all();
                $counts = [];
                foreach ($events->select('a.addons')->cursor() as $e) {
                    $ids = json_decode($e->addons ?? '{}', true)['addon_ids'] ?? [];
                    if (!is_array($ids)) continue;
                    foreach (array_unique(array_filter($ids, 'is_scalar')) as $id) {
                        if (isset($names[$id])) {
                            $counts[$names[$id]] = ($counts[$names[$id]] ?? 0) + 1;
                        }
                    }
                }
                $rows = self::addonCountsIncludingUnused($names, $counts);
                break;
            case 'addons_unused':
                $names = DB::table('addons')->pluck('name', 'id')->all();
                $used = [];
                foreach ($events->select('a.addons')->cursor() as $e) {
                    $ids = json_decode($e->addons ?? '{}', true)['addon_ids'] ?? [];
                    if (!is_array($ids)) continue;
                    foreach (array_unique(array_filter($ids, 'is_scalar')) as $id) {
                        if (isset($names[$id])) $used[(string) $names[$id]] = true;
                    }
                }
                foreach ($names as $name) {
                    if (!isset($used[(string) $name])) $rows[(string) $name] = 0;
                }
                break;
            case 'maps':
                $rows=$events->whereNotNull('a.map_id')->selectRaw('game_map.name AS label, COUNT(DISTINCT e.id) AS total')->groupBy('game_map.name')->pluck('total','label')->all();break;
            case 'courses':
                $rows=$this->courses($events)->selectRaw('a.name AS label, COUNT(DISTINCT e.id) AS total')->groupBy('a.name')->pluck('total','label')->all();break;
            case 'courses_month':
                foreach($this->courses($events)->select('e.date')->cursor() as $e){$m=substr($e->date,0,7);$rows[$m]=($rows[$m]??0)+1;}break;
            case 'courses_students':
            case 'course_mean':
            case 'editor_mean':
            case 'campaign_participants':
                $q=$metric==='courses_students'||$metric==='course_mean'?$this->courses($events):clone $events;
                $field=match($metric){'editor_mean'=>'editor.nick','campaign_participants'=>'camp.name',default=>'a.name'};
                $q=$this->participants($q)->whereNotNull($field)->selectRaw("$field AS label, e.id AS event_id, COUNT(DISTINCT part.user_id) AS total")->groupBy($field,'e.id');
                $counts=[];
                foreach($q->get() as $r){$rows[$r->label]=($rows[$r->label]??0)+$r->total;$counts[$r->label]=($counts[$r->label]??0)+1;}
                if(in_array($metric,['course_mean','editor_mean'],true))foreach($rows as $name=>&$n)$n=round($n/$counts[$name],2);
                unset($n);break;
            case 'operation_duration':case 'longest_operations':
                if(!Schema::hasTable('odin_statistics_sessions'))break;
                $q=$this->odinSessions($this->operations($events))->where('s.closed',true)
                    ->selectRaw('e.id, e.name, SUM(s.duration_seconds) AS seconds')->groupBy('e.id','e.name');
                $durations=$q->get();
                if($metric==='operation_duration' && $durations->count())$rows['Horas medias']=round($durations->avg('seconds')/3600,2);
                else foreach($durations as $r)$rows[($r->name??'Evento').' #'.$r->id]=round($r->seconds/3600,2);
                break;
        }
        $result=[];
        foreach($rows as $label=>$value)$result[]=['label'=>$label,'total'=>$value,'url'=>null];
        return $result;
    }
}
