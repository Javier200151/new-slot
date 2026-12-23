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
use App\Services\Statistics\StatisticsExplorerService;
use Illuminate\Validation\Rule;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PublicStatisticsController extends Controller
{
    public function index(Request $request, PublicStatisticsService $statistics): View
    {
        abort_unless(StatisticsSetting::current()->canView($request->user()), 403);

        $data = $request->validate([
            'analysis' => ['nullable', Rule::in(array_keys(StatisticsExplorerService::ANALYSES))],
            'odin_metric' => ['nullable', Rule::in(array_keys(MetricCatalog::PLAYER))],
            'domain' => ['nullable','in:players,events,courses,maps,addons,metopas'],
            'other_user' => ['nullable','integer','min:1','exists:users,id'],
            'activity' => ['nullable','integer','min:1','exists:activities,id'],
            'event' => ['nullable','integer','min:1','exists:events,id'],
            'addon' => ['nullable','integer','min:1','exists:addons,id'],
            'addons_active_only' => ['nullable','boolean'],
            'addons_include_unused' => ['nullable','boolean'],
            'metopa' => ['nullable','integer','min:1','exists:metopas,id'],
            'squad' => ['nullable','string','max:100'],
            'weekday' => ['nullable','integer','between:1,7'],
            'chart' => ['nullable','in:table,bar,horizontal,pie,doughnut,line,scatter,area'],
            'extra_metric' => ['nullable', Rule::in(array_merge(array_keys(MetricCatalog::PLAYER), array_keys(MetricCatalog::GENERAL)))],
            'badge' => ['nullable', 'integer', 'min:1'],
            'focus' => ['nullable', 'in:role,activity_type,editor,user'],
            'metric' => ['nullable', 'in:participations,events,missions'],
            'group' => ['nullable', 'in:user,role,month,editor,platform,activity_type,map,campaign'],
            'period' => ['nullable', Rule::in(array_keys(PublicStatisticsService::PERIODS))],
            'compare_period' => ['nullable', Rule::in(array_keys(PublicStatisticsService::PERIODS))],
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
        foreach (['user', 'editor','other_user'] as $field) {
            if (($data[$field] ?? 0) && ! User::query()->whereNull('deleted_at')->whereNotNull('promo_id')->whereKey((int)$data[$field])->exists()) {
                $filters[$field] = 0;
                $data[$field] = null;
            }
        }

        $badgeService = app(BadgeService::class);
        $badges = collect($badgeService->visible($request->user()));
        $selectedBadge = null;
        $badgeRows = [];
        $personalBadgeRow = null;
        $extraMetric = $data['extra_metric'] ?? null;
        $extraRows = [];
        if (!empty($data['badge'])) {
            $selectedBadge = $badges->firstWhere('id', (int)$data['badge']);
            abort_unless($selectedBadge, 404);
            // Las medallas utilizan sus reglas guardadas; filtros del explorador no las modifican.
            $fullBadgeRanking = $badgeService->ranking($selectedBadge);
            $badgeRows = array_slice($fullBadgeRanking, 0, 10);
            $personalBadgeRow = self::personalBadgeRow($fullBadgeRanking, $request->user()?->id);
        }
        if ($extraMetric) {
            $metrics = app(CommunityMetrics::class);
            $extraRows = isset(MetricCatalog::PLAYER[$extraMetric])
                ? $metrics->playerRows($extraMetric, $filters) : $metrics->generalRows($extraMetric, $filters);
            usort($extraRows, fn($a,$b)=> ($filters['sort']==='asc' ? 1 : -1)*($a['total']<=>$b['total']) ?: strcmp($a['label'],$b['label']));
        }
        if (in_array($extraMetric, ['addons', 'addons_unused'], true)) {
            // La opción «solo activos» se basa en el estado real del catálogo.
            // Los addons sin uso mantienen sus ceros en la consulta dedicada.
            $activeOnly = (bool) ($data['addons_active_only'] ?? true);
            $includeUnused = (bool) ($data['addons_include_unused'] ?? false);
            if ($activeOnly) {
                $activeNames = \Illuminate\Support\Facades\DB::table('addons')
                    ->where('active', true)->pluck('name')->flip();
                $extraRows = array_values(array_filter($extraRows,
                    static fn (array $row): bool => $activeNames->has((string) $row['label'])));
            }
            if ($extraMetric === 'addons' && !$includeUnused) {
                $extraRows = array_values(array_filter($extraRows,
                    static fn (array $row): bool => (float) $row['total'] > 0));
            }
        }
        if ($extraMetric === 'courses') {
            $extraRows = $statistics->courseEditionRows($filters);
        }
        // Instrucciones: mostrar TODOS los instructores con actividad, no solo el Top N.
        // CommunityMetrics devuelve únicamente usuarios con asignaciones reales.
        if ($extraMetric === 'courses_taught') {
            $extraRows = array_values(array_filter($extraRows, static fn (array $row): bool => (float) $row['total'] > 0));
        } else {
            $extraRows = array_slice($extraRows, 0, $extraMetric === 'courses' ? count($extraRows) : $filters['top']);
        }
        $explorer = app(StatisticsExplorerService::class)->explore($data);
        return view('statistics.index', [
            'advancedRows' => $explorer['rows'],
            'advancedNote' => $explorer['description'],
            'advancedFilters' => $explorer['filters'],
            'chart' => $data['chart'] ?? 'horizontal',
            'analyses' => StatisticsExplorerService::ANALYSES,
            'odinMetrics' => array_map(static fn($v)=>$v[0],array_filter(MetricCatalog::PLAYER,static fn($v)=>$v[2]==='odin')),
            'activities' => \Illuminate\Support\Facades\DB::table('activities')->whereNull('deleted_at')->orderBy('name')->pluck('name','id'),
            'eventsChoices' => \Illuminate\Support\Facades\DB::table('events as event_choice')
                ->join('event_status as choice_status','choice_status.id','=','event_choice.event_status_id')
                ->join('activities as choice_activity','choice_activity.id','=','event_choice.activity_id')
                ->whereNull('event_choice.deleted_at')->whereNull('choice_activity.deleted_at')
                ->where('event_choice.date','<=', now())
                ->whereRaw("UPPER(TRIM(choice_status.name)) IN ('ACTIVO','FINALIZADO')")
                ->orderByDesc('event_choice.date')->limit(350)
                ->get(['event_choice.id','event_choice.name','event_choice.date']),
            'addons' => \Illuminate\Support\Facades\DB::table('addons')->orderBy('name')->pluck('name','id'),
            'metopaChoices' => \Illuminate\Support\Facades\DB::table('metopas')->orderBy('name')->pluck('name','id'),
            'squadChoices' => \Illuminate\Support\Facades\DB::table('event_slots as slot_choice')
                ->join('events as event_for_squad','event_for_squad.id','=','slot_choice.event_id')
                ->join('event_status as status_for_squad','status_for_squad.id','=','event_for_squad.event_status_id')
                ->whereNull('event_for_squad.deleted_at')
                ->where('event_for_squad.date','<=', now())
                ->whereRaw("UPPER(TRIM(status_for_squad.name)) IN ('ACTIVO','FINALIZADO')")
                ->whereNotNull('slot_choice.slot_group')->distinct()->orderBy('slot_choice.slot_group')->pluck('slot_choice.slot_group'),
            'badges' => $badges,
            'selectedBadge' => $selectedBadge,
            'badgeRows' => $badgeRows,
            'personalBadgeRow' => $personalBadgeRow,
            'extraMetric' => $extraMetric,
            'extraRows' => $extraRows,
            'addonOptions' => ['active_only' => (bool) ($data['addons_active_only'] ?? true), 'include_unused' => (bool) ($data['addons_include_unused'] ?? false)],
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
            'members' => User::query()->whereNull('deleted_at')->whereNotNull('promo_id')->orderBy('nick')->pluck('nick', 'id'),
            'statuses' => Status::query()->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    /** Undécima fila visual, con posición real; no repetir miembros del Top 10. */
    public static function personalBadgeRow(array $ranking, ?int $userId): ?array
    {
        if ($userId === null) return null;
        foreach ($ranking as $position => $row) {
            if ((int) ($row['id'] ?? 0) === $userId) {
                return $position >= 10 ? array_replace($row, ['rank' => $position + 1]) : null;
            }
        }
        return ['id' => $userId, 'rank' => null, 'total' => null];
    }
}
