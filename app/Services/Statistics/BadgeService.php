<?php
namespace App\Services\Statistics;

use App\Models\StatisticBadge;
use App\Models\StatisticsSetting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class BadgeService
{
    public function __construct(private CommunityMetrics $metrics) {}

    public static function choose(array $rows, string $direction, ?int $holder = null, int $minEvents = 0, int $minSamples = 0): array
    {
        $rows=array_values(array_filter($rows,fn($r)=>$r['events'] >= $minEvents && $r['samples'] >= $minSamples && is_finite((float)$r['total']) && ($direction==='asc'||$r['total']>0)));
        usort($rows, function($a,$b)use($direction,$holder){
            $cmp=$a['total']<=>$b['total'];
            if($cmp!==0)return $direction==='asc'?$cmp:-$cmp;
            return (($b['id']===$holder)<=>($a['id']===$holder)) ?: ($a['id']<=>$b['id']);
        });
        return $rows;
    }

    /** The same supported filters as the statistics player ranking, saved per badge. */
    public static function badgeFilters(StatisticBadge $badge): array
    {
        return [
            'period' => $badge->filter_period ?: 'all',
            'platform' => (int) $badge->filter_platform,
            'activity_type' => (int) $badge->filter_activity_type,
            'map' => (int) $badge->filter_map,
            'campaign' => (int) $badge->filter_campaign,
            'status' => (int) $badge->filter_status,
        ];
    }

    public function ranking(StatisticBadge $badge,array $filters=[]): array
    {
        // Explicit preview filters override saved configuration; awards use only saved filters.
        return self::choose($this->metrics->playerRows($badge->metric,array_replace(self::badgeFilters($badge),$filters)),$badge->direction,$badge->holder_id,$badge->min_events,$badge->min_samples);
    }

    public function refresh(bool $odinOnly = false): int
    {
        if(!Schema::hasTable('statistic_badges'))return 0;
        // Order scheduled/manual and visibility refreshes so an older snapshot cannot
        // normally overwrite holders after a visibility change has been recalculated.
        return Cache::lock('statistics:badges:refresh',300)->block(5,fn()=>$this->refreshHolders($odinOnly));
    }

    private function refreshHolders(bool $odinOnly): int
    {
        $this->metrics->clearOdinCache();
        $cache=[];$count=0;
        $query=StatisticBadge::query()->where('is_active',true);
        if($odinOnly)$query->whereIn('metric',array_keys(array_filter(MetricCatalog::PLAYER,fn($metric)=>$metric[2]==='odin')));
        foreach($query->get() as $badge){
            $filters=self::badgeFilters($badge);
            $cacheKey=hash('sha256',json_encode([$badge->metric,$filters],JSON_THROW_ON_ERROR));
            $rows=$cache[$cacheKey]??=$this->metrics->playerRows($badge->metric,$filters);
            $count+=DB::transaction(function()use($badge,$rows){
                $fresh=StatisticBadge::query()->whereKey($badge->id)->lockForUpdate()->first();
                if(!$fresh || !$fresh->is_active || $fresh->metric!==$badge->metric)return 0;
                // Re-evaluate the edited badge rather than committing a stale ranking.
                if(self::badgeFilters($fresh)!==self::badgeFilters($badge))return 0;
                $winner=self::choose($rows,$fresh->direction,$fresh->holder_id,$fresh->min_events,$fresh->min_samples)[0]??null;
                $id=$winner['id']??null;$value=$winner['total']??null;
                if($fresh->holder_id==$id && $fresh->holder_value==$value)return 0;
                $fresh->forceFill(['holder_id'=>$id,'holder_value'=>$value])->saveQuietly();
                return 1;
            },3);
        }
        return $count;
    }

    /** Repair an existing Student/Alumno badge whose criterion changed but holder_id was not recalculated. */
    public function syncMissingStudentHolder(): void
    {
        if (!Schema::hasTable('statistic_badges')) return;
        $badge = StatisticBadge::query()->where('metric','students_slots')
            ->where('is_active',true)->whereNull('holder_id')->first();
        if (!$badge) return;
        Cache::lock('statistics:student-award-sync', 30)->get(function () use ($badge): void {
            $fresh = StatisticBadge::query()->whereKey($badge->id)->first();
            if (!$fresh || !$fresh->is_active || $fresh->holder_id !== null || $fresh->metric !== 'students_slots') return;
            $winner = $this->ranking($fresh)[0] ?? null;
            if (!$winner || (float)$winner['total']<=0) return;
            StatisticBadge::query()->whereKey($fresh->id)->whereNull('holder_id')
                ->where('metric','students_slots')
                ->update(['holder_id'=>(int)$winner['id'], 'holder_value'=>(float)$winner['total'], 'updated_at'=>now()]);
        });
    }

    public function forProfile(User $subject,?User $viewer): iterable
    {
        $setting=StatisticsSetting::current();
        if(!$setting->is_enabled||!$setting->show_user_profiles||!Schema::hasTable('statistic_badges'))return [];
        // Public profile badges are explicitly public; private badges are visible only to their holder and admins.
        return StatisticBadge::query()->where('is_active',true)->where('holder_id',$subject->id)
            ->when(!$viewer || ($viewer->id!==$subject->id && !$viewer->hasRole('admin')),fn($q)=>$q->where('show_public',true))
            ->orderBy('display_order')->orderBy('id')->get();
    }

    public function visible(?User $viewer): iterable
    {
        if(!Schema::hasTable('statistic_badges'))return [];
        $this->syncMissingStudentHolder();
        return StatisticBadge::query()->with('holder')->where('is_active',true)
            ->when(!$viewer?->hasRole('admin'),fn($q)=>$q->where('show_public',true))
            ->orderBy('display_order')->orderBy('id')->get();
    }
}
