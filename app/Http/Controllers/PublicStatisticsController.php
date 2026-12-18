<?php

namespace App\Http\Controllers;

use App\Models\ActivityType;
use App\Models\Campaign;
use App\Models\GameMap;
use App\Models\Platform;
use App\Models\SlotType;
use App\Models\StatisticsSetting;
use App\Models\Status;
use App\Models\User;
use App\Services\PublicStatisticsService;
use App\Services\Statistics\BadgeService;
use App\Services\Statistics\CommunityMetrics;
use App\Services\Statistics\MetricCatalog;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicStatisticsController extends Controller
{
    public function index(Request $request, PublicStatisticsService $statistics): View
    {
        abort_unless(StatisticsSetting::current()->canView($request->user()), 403);

        $data = $request->validate([
            'extra_metric' => ['nullable', Rule::in(array_merge(array_keys(MetricCatalog::PLAYER), array_keys(MetricCatalog::GENERAL)))],
            'badge' => ['nullable', 'integer', 'min:1'],
            'focus' => ['nullable', 'in:role,activity_type,editor,user'],
            'metric' => ['nullable', 'in:participations,events,missions'],
            'group' => ['nullable', 'in:user,role,month,editor,platform,activity_type,map,campaign'],
            'period' => ['nullable', 'in:1m,3m,6m,12m,year,all,custom'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'platform' => ['nullable', 'integer', 'min:1', 'exists:platforms,id'],
            'activity_type' => ['nullable', 'integer', 'min:1', 'exists:activity_types,id'],
            'map' => ['nullable', 'integer', 'min:1', 'exists:maps,id'],
            'campaign' => ['nullable', 'integer', 'min:1', 'exists:campaign,id'],
            'role' => ['nullable', 'integer', 'min:1', 'exists:slot_types,id'],
            'user' => ['nullable', 'integer', 'min:1', 'exists:users,id'],
            'editor' => ['nullable', 'integer', 'min:1', 'exists:users,id'],
            'status' => ['nullable', 'integer', 'min:1', 'exists:status,id'],
            'top' => ['nullable', 'integer', 'in:5,10,20,50,100'],
            'sort' => ['nullable', 'in:asc,desc'],
        ]);
        $filters = $statistics->normalized($data);
        // No usar nombres de usuarios eliminados o sin perfil público como filtros.
        foreach (['user', 'editor'] as $field) {
            if ($filters[$field] && ! User::query()->whereNotNull('promo_id')->whereKey($filters[$field])->exists()) {
                $filters[$field] = 0;
            }
        }

        $badgeService = app(BadgeService::class);
        $badges = collect($badgeService->visible($request->user()));
        $selectedBadge = null;
        $extraMetric = $data['extra_metric'] ?? null;
        $extraRows = [];
        if (!empty($data['badge'])) {
            $selectedBadge = $badges->firstWhere('id', (int)$data['badge']);
            abort_unless($selectedBadge, 404);
            // Ranking is computed for the selected period, while the actual holder stays historical.
            $extraMetric = $selectedBadge->metric;
            $extraRows = $badgeService->ranking($selectedBadge, $filters);
        } elseif ($extraMetric) {
            $metrics = app(CommunityMetrics::class);
            $extraRows = isset(MetricCatalog::PLAYER[$extraMetric])
                ? $metrics->playerRows($extraMetric, $filters) : $metrics->generalRows($extraMetric, $filters);
            usort($extraRows, fn($a,$b)=> ($filters['sort']==='asc' ? 1 : -1)*($a['total']<=>$b['total']) ?: strcmp($a['label'],$b['label']));
        }
        $extraRows = array_slice($extraRows,0,$filters['top']);
        return view('statistics.index', [
            'badges' => $badges,
            'selectedBadge' => $selectedBadge,
            'extraMetric' => $extraMetric,
            'extraRows' => $extraRows,
            'filters' => $filters,
            'rows' => $statistics->ranking($filters),
            'metricOptions' => PublicStatisticsService::METRICS,
            'groupOptions' => PublicStatisticsService::GROUPS,
            'periodOptions' => PublicStatisticsService::PERIODS,
            'platforms' => Platform::query()->orderBy('name')->pluck('name', 'id'),
            'activityTypes' => ActivityType::query()->orderBy('name')->pluck('name', 'id'),
            'maps' => GameMap::query()->orderBy('name')->pluck('name', 'id'),
            'campaigns' => Campaign::query()->orderBy('name')->pluck('name', 'id'),
            'roles' => SlotType::query()->orderBy('name')->pluck('name', 'id'),
            'members' => User::query()->whereNotNull('promo_id')->orderBy('nick')->pluck('nick', 'id'),
            'statuses' => Status::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }
}
