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

    public function ranking(StatisticBadge $badge,array $filters=[]): array
    {
        return self::choose($this->metrics->playerRows($badge->metric,$filters),$badge->direction,$badge->holder_id,$badge->min_events,$badge->min_samples);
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
            $rows=$cache[$badge->metric]??=$this->metrics->playerRows($badge->metric,['period'=>'all']);
            $count+=DB::transaction(function()use($badge,$rows){
                $fresh=StatisticBadge::query()->whereKey($badge->id)->lockForUpdate()->first();
                if(!$fresh || !$fresh->is_active || $fresh->metric!==$badge->metric)return 0;
                $winner=self::choose($rows,$fresh->direction,$fresh->holder_id,$fresh->min_events,$fresh->min_samples)[0]??null;
                $id=$winner['id']??null;$value=$winner['total']??null;
                if($fresh->holder_id==$id && $fresh->holder_value==$value)return 0;
                $fresh->forceFill(['holder_id'=>$id,'holder_value'=>$value])->saveQuietly();
                return 1;
            },3);
        }
        return $count;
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
        return StatisticBadge::query()->with('holder')->where('is_active',true)
            ->when(!$viewer?->hasRole('admin'),fn($q)=>$q->where('show_public',true))
            ->orderBy('display_order')->orderBy('id')->get();
    }
}
