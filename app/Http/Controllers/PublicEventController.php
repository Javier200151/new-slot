<?php

namespace App\Http\Controllers;

use App\Models\Addon;
use App\Models\Event;
use App\Models\EventComment;
use App\Models\EventSlot;
use App\Models\EventSlotHistory;
use App\Models\EventReservation;
use App\Models\Faction;
use App\Models\ActivityType;
use App\Models\RecruitmentReentryReview;
use App\Models\SlotType;
use App\Models\User;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Illuminate\Validation\Rule;
use Illuminate\Http\JsonResponse;
use App\Notifications\EventCommentReplyNotification;
use App\Notifications\EventSlotChangedNotification;
use App\Models\Ally;
use App\Models\Stream;
use App\Models\EventMedia;
use App\Filament\Resources\Events\EventResource;
use App\Services\CourseMetopaAwardService;
use App\Services\CommunityRouletteService;
use App\Services\RecruitmentOfficialEventEligibilityService;
use App\Support\ActivityTypeAccess;
use App\Support\OrbatAssignmentAccess;
use App\Support\BriefingMarkup;
use App\Support\BriefingSectionImages;
use App\Support\RadioNetworkOrder;
use App\Support\EventUnreadActivity;

class PublicEventController extends Controller
{
    private const RESERVATION_SLOT = EventSlotHistory::RESERVATION_SLOT_KEY;

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['nullable', 'integer', 'between:2000,2100'],
            'type' => ['nullable', 'integer', 'exists:activity_types,id'],
            'date_from' => ['nullable', 'date_format:Y-m-d'],
            'date_to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:date_from'],
        ]);

        $today = CarbonImmutable::today();
        $month = (int) ($filters['month'] ?? $today->month);
        $year = (int) ($filters['year'] ?? $today->year);
        $selectedTypeId = isset($filters['type']) ? (int) $filters['type'] : null;

        $monthStart = CarbonImmutable::create($year, $month)->startOfMonth();
        $monthEnd = $monthStart->endOfMonth();
        $selectedDateFrom = $filters['date_from'] ?? $monthStart->toDateString();
        $selectedDateTo = $filters['date_to'] ?? $monthEnd->toDateString();
        $hasListFilters = $selectedTypeId
            || $selectedDateFrom !== $monthStart->toDateString()
            || $selectedDateTo !== $monthEnd->toDateString();

        $eventsQuery = Event::query()
            ->whereHas('eventStatus', fn ($query) => $query
                ->whereIn('name', ['ACTIVO', 'FINALIZADO', 'CANCELADO', 'BORRADOR']))
            ->with([
                'eventStatus',
                'eventResult',
                'activity.activityType',
                'activity.campaign',
                'activity.period',
                'activity.platform',
                'activity.map',
                'slots:id,event_id,slot_key,user_id,ally_id',
                'slots.ally:id,name,image,url',
            ])
            ->withCount([
                'slots as occupied_slots_count' => fn ($query) => $query
                    ->where(fn ($query) => $query
                        ->whereNotNull('user_id')
                        ->orWhereNotNull('ally_id')),
            ]);

        $calendarEvents = (clone $eventsQuery)
            ->whereBetween('date', [$monthStart->startOfDay(), $monthEnd->endOfDay()])
            ->orderBy('date')
            ->get();

        $this->setVisibleOccupiedSlotsCount(
            $calendarEvents
        );
        $eventsByDate = $calendarEvents->groupBy(
            fn (Event $event): string => $event->date->toDateString(),
        );

        $calendarStart = $monthStart->startOfWeek(CarbonInterface::MONDAY);
        $calendarEnd = $monthEnd->endOfWeek(CarbonInterface::SUNDAY);
        $calendarDays = collect();

        for ($day = $calendarStart; $day->lte($calendarEnd); $day = $day->addDay()) {
            $calendarDays->push([
                'date' => $day,
                'is_current_month' => $day->month === $month,
                'is_today' => $day->isSameDay($today),
                'events' => $eventsByDate->get($day->toDateString(), collect()),
            ]);
        }

        $listedEvents = (clone $eventsQuery)
            ->whereBetween('date', [
                CarbonImmutable::parse($selectedDateFrom)->startOfDay(),
                CarbonImmutable::parse($selectedDateTo)->endOfDay(),
            ])
            ->when(
                $selectedTypeId,
                fn ($query) => $query->whereHas(
                    'activity',
                    fn ($query) => $query->where('activity_type_id', $selectedTypeId),
                ),
            )
            ->orderByDesc('date')
            ->get();

        $this->setVisibleOccupiedSlotsCount(
            $listedEvents
        );

        $activityTypes = ActivityType::query()
            ->orderBy('name')
            ->get(['id', 'name', 'color']);

        $monthNames = [
            1 => 'Enero',
            2 => 'Febrero',
            3 => 'Marzo',
            4 => 'Abril',
            5 => 'Mayo',
            6 => 'Junio',
            7 => 'Julio',
            8 => 'Agosto',
            9 => 'Septiembre',
            10 => 'Octubre',
            11 => 'Noviembre',
            12 => 'Diciembre',
        ];

        $unreadEventActivity = $request->user()
            ? EventUnreadActivity::forEvents(
                $calendarEvents->concat($listedEvents), (int) $request->user()->id,
            )
            : [];

        $hasUnreadEventNews = $request->user()
            && ($request->user()->status?->name === 'ACTIVO' || $request->user()->hasRole('admin'))
            ? app(\App\Services\EventNewsBatchService::class)->hasUnread($request->user())
            : false;

        return view('events.index', [
            'hasUnreadEventNews' => $hasUnreadEventNews,
            'unreadEventActivity' => $unreadEventActivity,
            'calendarDays' => $calendarDays,
            'listedEvents' => $listedEvents,
            'activityTypes' => $activityTypes,
            'selectedTypeId' => $selectedTypeId,
            'selectedDateFrom' => $selectedDateFrom,
            'selectedDateTo' => $selectedDateTo,
            'hasListFilters' => $hasListFilters,
            'month' => $month,
            'year' => $year,
            'monthName' => $monthNames[$month],
            'monthNames' => $monthNames,
            'previousMonth' => $monthStart->subMonth(),
            'nextMonth' => $monthStart->addMonth(),
        ]);
    }

    /** Resumen de novedades de los eventos ACTIVO, basado en las estrellas existentes. */
    public function news(Request $request, \App\Services\EventNewsBatchService $service): View
    {
        abort_unless(
            $request->user()?->status?->name === 'ACTIVO'
            || $request->user()?->hasRole('admin'),
            403,
        );

        // La visita cierra el lote de novedades pendientes. Se muestran en
        // color en esta primera apertura y quedarán atenuadas al regresar.
        $updates = $service->open($request->user());

        return view('events.news', compact('updates'));
    }

    public function show(Event $event): View
    {
        $event->load([
            'eventStatus',
            'eventResult',
            'campaignAar',
            'activity.activityType',
            'activity.activityStatus',
            'activity.campaign',
            'activity.period',
            'activity.platform',
            'activity.map',
            'activity.days',
            'activity.editor',
            'activity.editorAlly',
            'activity.metopa',
            'activity.enemyFactions.army.country',
            'activity.enemyFactions.side',
            'slots.user.mainSqaGroup',
            'slots.user.status',
            'slots.ally',
            'reservations.user.mainSqaGroup',
        ]);

        // MySQL suele comparar los estados sin distinguir mayúsculas/minúsculas,
        // pero PHP sí lo hace. Normalizamos aquí para que un BORRADOR (aunque
        // el nombre haya sido guardado como "Borrador" o con espacios) no termine
        // en un 404 al abrir su ficha pública.
        $eventStatusName = strtoupper(trim((string) $event->eventStatus?->name));

        abort_unless(
            in_array($eventStatusName, ['ACTIVO', 'FINALIZADO', 'CANCELADO', 'BORRADOR'], true),
            404,
        );

        // Los borradores se pueden consultar, pero la ficha es completamente
        // informativa: nada del ORBAT, comentarios o edición queda habilitado.
        $isReadOnly = $eventStatusName === 'BORRADOR';

        // Compatibilidad con eventos creados antes de que el ORBAT usase slot_key.
        if (! $isReadOnly) {
            $event->ensureOrbatSlotKeys();
        }

        $activity = $event->activity;
        abort_if($activity === null, 404);

        // Relación persistida por event_id: también detecta AAR de campañas antiguas.
        // Jamás enlazamos borradores ni informes ocultos en la ficha pública.
        $publishedAar = $eventStatusName === 'FINALIZADO'
            && $activity->campaign_id !== null
            && $event->campaignAar?->isPublished()
            && (bool) $event->campaignAar->is_visible;

        /*
        |--------------------------------------------------------------------------
        | Emisiones activas de este evento
        |--------------------------------------------------------------------------
        |
        | Utilizamos exactamente el mismo criterio que la página /directos:
        |
        | - Stream habilitado.
        | - Streamer habilitado.
        | - Asociado a este evento.
        |
        */

        $activeEventStreams =
            Stream::query()
                ->where(
                    'event_id',
                    $event->id
                )
                ->where(
                    'enabled',
                    true
                )
                ->whereHas(
                    'streamer',
                    fn ($query) =>
                        $query->where(
                            'enable',
                            true
                        )
                )
                ->with(
                    'streamer.user'
                )
                ->orderByDesc(
                    'started_at'
                )
                ->get();

        $orbatData = $this->orbatViewData($event, $isReadOnly, $eventStatusName);
        $user = auth()->user();

        $isAdmin =
            $user?->hasRole('admin')
            ?? false;

        $canAccessFilament =
            $isAdmin
            || ($user?->can('filament.access') ?? false);

        $canEditActivity = ! $isReadOnly &&
            $canAccessFilament
            && (
                $isAdmin
                || (
                    $user
                    && $event->activity
                    && $user->can(
                        'update',
                        $event->activity
                    )
                )
            );

        $canEditEvent = ! $isReadOnly &&
            $canAccessFilament
            && (
                $isAdmin
                || (
                    $user
                    && $user->can(
                        'update',
                        $event
                    )
                )
            );

        $courseMetopaService = app(CourseMetopaAwardService::class);

        $canAwardCourseMetopa =
            $canEditEvent
            && $courseMetopaService->canAwardForUser(
                $event,
                $user,
            );

        $courseMetopaAwardUrl = $canAwardCourseMetopa
            ? EventResource::getUrl(
                'edit',
                [
                    'record' => $event,
                    'awardCourseMetopa' => 1,
                ],
            )
            : null;

        /*
        |--------------------------------------------------------------------------
        | Multimedia del evento
        |--------------------------------------------------------------------------
        */

        $eventMedia =
            EventMedia::query()
                ->where('event_id', $event->id)
                ->with('user')
                ->latest('created_at')
                ->latest('id')
                ->get();

        $eventClips =
            $eventMedia
                ->where(
                    'type',
                    EventMedia::TYPE_CLIP
                )
                ->values();

        $eventVods =
            $eventMedia
                ->where(
                    'type',
                    EventMedia::TYPE_VOD
                )
                ->values();

        $eventPhotos =
            $eventMedia
                ->where(
                    'type',
                    EventMedia::TYPE_PHOTO
                )
                ->values();

        // Los clips y VODs vinculados desde sus propios apartados aparecen
        // junto a la multimedia original, sin crear registros duplicados.
        $linkedMedia = app(\App\Services\EventCommunityMediaService::class)->forEvent($event, $eventMedia);
        $eventClips = $linkedMedia['clips'];
        $eventVods = $linkedMedia['vods'];


        /*
        |--------------------------------------------------------------------------
        | Permisos multimedia
        |--------------------------------------------------------------------------
        */

        $canAddEventMedia =
            $this->canAddEventMedia(
                $event,
                $user
            );

        $canModerateEventMedia =
            $this->canModerateEventMedia(
                $event,
                $user
            );

        $canUseEditorMode =
            $canEditActivity
            || $canEditEvent;

        $description = $activity->description ?? [];
        $descriptionSections = ($activity->activityType?->usesBriefing() ?? true)
            ? collect($description['sections'] ?? [])
            : collect();

        if ($descriptionSections->isEmpty() && filled($description['content'] ?? null)) {
            $descriptionSections = collect([[
                'title' => 'Descripción',
                'content' => $description['content'],
            ]]);
        }

        $descriptionSections = $descriptionSections
        ->map(function (array $section): array {
            $position = $section['image_position'] ?? 'left';

            if (! in_array(
                $position,
                ['left', 'right', 'top', 'bottom'],
                true
            )) {
                $position = 'left';
            }

            $alignment = $section['image_alignment'] ?? 'left';

            if (! in_array(
                $alignment,
                ['left', 'center', 'right'],
                true
            )) {
                $alignment = 'left';
            }

            $width = (string) ($section['image_width'] ?? '40');

            if (! in_array(
                $width,
                ['33', '40', '50', '66', '100'],
                true
            )) {
                $width = '40';
            }

            /*
            * 100% no tiene sentido con texto al lado.
            * Lo convertimos automáticamente en imagen superior.
            */
            if (
                $width === '100'
                && in_array($position, ['left', 'right'], true)
            ) {
                $position = 'top';
            }

            $images = BriefingSectionImages::forDisplay($section);
            $firstImage = $images[0] ?? null;

            return [
                'title' => BriefingMarkup::render(
                    $section['title'] ?? 'Descripción'
                ),

                'content' => BriefingMarkup::render(
                    $section['content'] ?? ''
                ),

                'images' => $images,

                // Compatibilidad temporal con vistas/consumidores de una imagen.
                'image' => $firstImage['image'] ?? null,
                'image_position' => $firstImage['image_position'] ?? $position,
                'image_alignment' => $firstImage['image_alignment'] ?? $alignment,
                'image_width' => $firstImage['image_width'] ?? $width,
                'image_caption' => $firstImage['image_caption'] ?? ($section['image_caption'] ?? null),
            ];
        });

        $radioNetworks = ($activity->activityType?->usesRadio() ?? true)
            ? collect(RadioNetworkOrder::ordered($activity->radio['networks'] ?? []))
                ->filter(fn (array $network): bool => (bool) ($network['visible'] ?? true))
                ->values()
            : collect();

        $usesAddons = $activity->activityType?->usesAddons() ?? true;
        $isReforger = $activity->platform?->isReforger() ?? false;

        $addonActivity = in_array($eventStatusName, ['ACTIVO', 'BORRADOR'], true)
            ? \App\Services\MissionControl\CampaignLaunchConfiguration::source($activity) : $activity;
        $addons = ($usesAddons && ! $isReforger)
            ? Addon::query()
                ->whereIn('id', $addonActivity->addons['addon_ids'] ?? [])
                ->where('active', true)
                ->orderBy('name')
                ->get()
            : collect();

        $addonPackageUrl = ($usesAddons && $isReforger)
            ? trim((string) $activity->addon_package_url)
            : '';

        $eventBriefingExtra = ($activity->activityType?->usesEventBriefing() ?? true)
            && filled($event->briefing_extra)
                ? BriefingMarkup::render((string) $event->briefing_extra)
                : null;

        $ancillaryData = $this->orbatAncillaryData($event);

        if ($eventStatusName === 'ACTIVO' && auth()->check() && ! request()->headers->has('X-SQA-Orbat-Refresh')) {
            $receiptKey = ['user_id' => auth()->id(), 'event_id' => $event->id];
            $previousReceipt = DB::table('event_view_receipts')
                ->where($receiptKey)
                ->first();
            $rememberedNews = app(\App\Services\EventNewsService::class)
                ->rememberedStructure($event, $previousReceipt);

            // Se guarda el resumen antes de actualizar la última visita.
            // Así las novedades vistas siguen disponibles durante 14 días.
            DB::table('event_view_receipts')->updateOrInsert(
                $receiptKey,
                ['last_viewed_at' => now(),
                    'visible_slot_count' => $event->getOrbatSlotsCount(),
                    'occupied_slot_count' => $event->slots->filter(fn ($slot): bool => $slot->user_id !== null || $slot->ally_id !== null)->count(),
                    'orbat_slot_snapshot' => json_encode(EventUnreadActivity::slotSnapshot($event), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'event_news_structure' => json_encode($rememberedNews, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ],
            );
        }

        // The current ODIN statistics revision is sufficient, even if the event is still active.
        $eventOdinBadges = app(\App\Services\Statistics\EventOdinBadgeProgress::class)
            ->forEvent($event, $user);

        return view('events.show', array_merge($orbatData, $ancillaryData, compact(
            'addons',
            'descriptionSections',
            'event',
            'activity',
            'publishedAar',
            'radioNetworks',
            'canEditEvent',
            'canEditActivity',
            'canUseEditorMode',
            'activeEventStreams',
            'eventClips',
            'eventVods',
            'eventOdinBadges',
            'eventPhotos',
            'addonPackageUrl',
            'eventBriefingExtra',
            'canAddEventMedia',
            'canModerateEventMedia',
            'canAwardCourseMetopa',
            'courseMetopaAwardUrl',
            'isReadOnly',
        )));
    }

    private function orbatViewData(Event $event, bool $isReadOnly, string $eventStatusName): array
    {
        $activity = $event->activity;
        $groups = ($activity->activityType?->usesOrbat() ?? true)
            ? collect($event->orbat['groups'] ?? [])
                ->filter(fn (array $group): bool => (bool) ($group['visible'] ?? true))
            : collect();

        $factions = Faction::query()
            ->with(['army', 'side'])
            ->whereIn('id', $groups->pluck('faction_id')->filter()->unique())
            ->get()
            ->keyBy('id');

        $slotTypeIds = $groups
            ->flatMap(fn (array $group): array => $group['slots'] ?? [])
            ->pluck('slot_type_id')
            ->filter()
            ->unique();
        $slotTypes = SlotType::query()
            ->with('statuses:id')
            ->whereIn('id', $slotTypeIds)
            ->get()
            ->keyBy('id');
        $assignments = $event->slots->keyBy('slot_key');
        $currentUserSlot = auth()->check()
            ? $event->slots->firstWhere('user_id', auth()->id())
            : null;

        $canAcceptReservations = $event->acceptsReservations();

        $eventReservations = $event->reservations
            ->filter(fn (EventReservation $reservation): bool => $reservation->user !== null && ! $reservation->user->trashed())
            ->values();
        $currentUserReservation = auth()->check()
            ? $eventReservations->firstWhere('user_id', auth()->id())
            : null;

        $recruitmentEligibility = app(RecruitmentOfficialEventEligibilityService::class);
        $hasPendingReserveRetutoring = auth()->check()
            && $recruitmentEligibility->hasPendingReserveRetutoring(auth()->user());

        $currentUserCanReserve = auth()->check()
            && ! $hasPendingReserveRetutoring
            && ($event->activity?->activityType?->allowsReservationStatus(
                auth()->user()->status_id, auth()->user()->status?->name
            ) ?? in_array(strtoupper(trim((string) auth()->user()->status?->name)), ['ACTIVO', 'RESERVA', 'RECLUTA'], true));
        $reservedUserIds = $eventReservations
            ->pluck('user_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->values();

        $rouletteLockRoom = $isReadOnly
            ? null
            : app(CommunityRouletteService::class)->activeRoomForEvent($event);

        $isRegistrationOpen = ! $isReadOnly
            && $eventStatusName === 'ACTIVO'
            && $rouletteLockRoom === null;
        $canManageOrbat = ! $isReadOnly
            && $rouletteLockRoom === null
            && $this->canManageOrbat(
                auth()->user(),
                $event,
            );
        /*
        |--------------------------------------------------------------------------
        | Personas / aliados asignables manualmente al ORBAT
        |--------------------------------------------------------------------------
        |
        | Solo los necesitamos para gestores del ORBAT y eventos ACTIVOS.
        |
        | Los usuarios que ya están ocupando un slot no aparecen en la lista,
        | porque para ellos ya tenemos la función de arrastrar/mover.
        |
        | Los aliados SÍ pueden aparecer siempre porque un mismo clan puede
        | ocupar tantos slots como sea necesario.
        |
        */

        $orbatAssignableUsers = collect();

        $orbatAssignableAllies = collect();

        if (
            $canManageOrbat
            && $event->eventStatus?->name === 'ACTIVO'
        ) {
            $assignedUserIds =
                $event->slots
                    ->pluck('user_id')
                    ->filter()
                    ->map(
                        fn ($id): int =>
                            (int) $id
                    )
                    ->values()
                    ->all();

            $orbatAssignableUsers =
                User::query()
                    ->with('status:id,name')
                    ->when(
                        $assignedUserIds !== [],
                        fn ($query) =>
                            $query->whereNotIn(
                                'id',
                                $assignedUserIds
                            )
                    )
                    ->whereDoesntHave(
                        'pendingRecruitmentReentryReview',
                        fn ($query) => $query
                            ->where('review_type', RecruitmentReentryReview::TYPE_RESERVE_TO_ACTIVE)
                            ->whereNull('resolved_at')
                    )
                    ->whereIn('status_id', collect(\App\Models\Status::query()->pluck('id'))
                        ->filter(fn ($id) => ActivityTypeAccess::can(auth()->user(), 'event-orbat', 'assign-status-' . $id, $event->activity?->activity_type_id))
                        ->all())
                    ->orderBy('nick')
                    ->get([
                        'id',
                        'nick',
                        'status_id',
                    ])
                    ->each(function (User $candidate) use ($reservedUserIds): void {
                        $candidate->setAttribute(
                            'is_event_reservation',
                            $reservedUserIds->contains((int) $candidate->id),
                        );
                    })
                    ->sort(function (User $a, User $b): int {
                        $reserveComparison = ((int) ! $a->getAttribute('is_event_reservation'))
                            <=> ((int) ! $b->getAttribute('is_event_reservation'));

                        return $reserveComparison !== 0
                            ? $reserveComparison
                            : strcasecmp((string) $a->nick, (string) $b->nick);
                    })
                    ->values();

            $orbatAssignableAllies =
                Ally::query()
                    ->when(! OrbatAssignmentAccess::canAssignAlly(auth()->user(), $event), fn ($query) => $query->whereRaw('1 = 0'))
                    ->orderBy('name')
                    ->get([
                        'id',
                        'name',
                        'image',
                    ]);
        }
        $visibleOrbatGroups = $groups
            ->map(function (array $group) use ($event, $assignments, $currentUserSlot, $factions, $isRegistrationOpen, $slotTypes, $hasPendingReserveRetutoring): array {
                $group['faction'] = $factions->get((int) ($group['faction_id'] ?? 0));
                $group['slots'] = collect($group['slots'] ?? [])
                    ->filter(fn (array $slot): bool => (bool) ($slot['visible'] ?? true))
                    ->map(function (array $slot) use ($event, $assignments, $currentUserSlot, $isRegistrationOpen, $slotTypes, $hasPendingReserveRetutoring): array {
                        $slotKey = $slot['slot_key'] ?? null;
                        $slot['slot_key'] = $slotKey;
                        $slot['slot_type'] = $slotTypes->get((int) ($slot['slot_type_id'] ?? 0));
                        $slot['assignment'] = filled($slotKey) ? $assignments->get($slotKey) : null;
                        $slot['is_occupied'] = (bool) ($slot['assignment']?->user_id || $slot['assignment']?->ally_id);
                        $slot['is_owned_by_user'] = auth()->check()
                            && (int) $slot['assignment']?->user_id === (int) auth()->id();
                        $slot['is_allowed_for_user'] = auth()->check()
                            && $slot['slot_type']?->statuses->contains('id', auth()->user()->status_id);
                        $slot['can_register'] = $isRegistrationOpen
                            && auth()->check()
                            && ! $hasPendingReserveRetutoring
                            && ($event->activity?->activityType?->allowsParticipationStatus(auth()->user()->status_id) ?? true)
                            && filled($slotKey)
                            && ! $slot['is_occupied']
                            && $slot['is_allowed_for_user'];
                        $slot['will_move_user'] = $slot['can_register'] && $currentUserSlot !== null;

                        return $slot;
                    })
                    ->values();

                return $group;
            })
            ->values();

        return compact('canManageOrbat', 'visibleOrbatGroups', 'orbatAssignableUsers', 'orbatAssignableAllies', 'rouletteLockRoom', 'eventReservations', 'canAcceptReservations', 'currentUserReservation', 'currentUserCanReserve', 'currentUserSlot', 'hasPendingReserveRetutoring');
    }

    private function orbatAncillaryData(Event $event): array
    {
        $eventComments = EventComment::query()
            ->where('event_id', $event->id)
            ->with('user.mainSqaGroup')
            ->orderByDesc('is_pinned')
            ->oldest('created_at')
            ->oldest('id')
            ->get();
        $commentsByParent = $eventComments->groupBy(
            fn (EventComment $comment): int|string => $comment->parent_id ?? 'root',
        );

        $slotHistory = EventSlotHistory::query()
            ->where('event_id', $event->id)
            ->with([
                'ally',
                'changedBy',
                'fromArmy',
                'fromSlotType',
                'toArmy',
                'toSlotType',
                'user',
            ])
            ->latest('created_at')
            ->latest('id')
            ->get();

        return compact('eventComments', 'commentsByParent', 'slotHistory');
    }

    public function orbatFragment(Event $event): JsonResponse
    {
        return response()->json(['fragments' => $this->renderOrbatFragments($event)])
            ->header('Cache-Control', 'private, no-store');
    }

    private function renderOrbatFragments(Event $event): array
    {
        // Fresh authoritative state, with no briefing, streams, addons, layout or view receipt.
        $event = Event::query()->findOrFail($event->id);
        $event->load([
            'eventStatus', 'activity.activityType',
            'slots.user.mainSqaGroup', 'slots.user.status', 'slots.ally',
            'reservations.user.mainSqaGroup',
        ]);
        $eventStatusName = strtoupper(trim((string) $event->eventStatus?->name));
        abort_unless(in_array($eventStatusName, ['ACTIVO', 'FINALIZADO', 'CANCELADO', 'BORRADOR'], true), 404);
        abort_if($event->activity === null, 404);
        $isReadOnly = $eventStatusName === 'BORRADOR';
        // Legacy keys are repaired on normal page visits, not on live refreshes.
        $data = array_merge(compact('event', 'isReadOnly'), $this->orbatViewData($event, $isReadOnly, $eventStatusName), $this->orbatAncillaryData($event));
        return [
            'orbat' => view('events.partials.orbat', $data)->render(),
            'reservations' => view('events.partials.orbat-reservations', $data)->render(),
            'history' => view('events.partials.orbat-history', $data)->render(),
            'departure' => view('events.partials.orbat-departure', $data)->render(),
            'comments' => view('events.partials.orbat-comments', $data)->render(),
            'roulette' => view('events.partials.orbat-roulette-lock', $data)->render(),
            'roulette_room_id' => $data['rouletteLockRoom']?->id,
        ];
    }

    public function orbatMutationResponse(Event $event, array $result): JsonResponse
    {
        // Opt-in preserves existing API clients. A failed view render must never
        // change a successful, already committed mutation into an HTTP failure.
        if (request()->header('X-SQA-Orbat-Fragment') === '1') {
            try {
                $result['fragments'] = $this->renderOrbatFragments($event);
            } catch (\Throwable $exception) {
                report($exception);
                $result['fragments'] = null;
            }
        }
        return response()->json($result)->header('Cache-Control', 'private, no-store');
    }

    /*
    |--------------------------------------------------------------------------
    | AÑADIR CLIP / VOD
    |--------------------------------------------------------------------------
    */

    public function storeMedia(
        Event $event,
        Request $request,
    ): RedirectResponse {
        $event->loadMissing('eventStatus');

        $user = $request->user();

        if ($event->eventStatus?->name !== 'FINALIZADO') {
            throw ValidationException::withMessages([
                'media' => 'Solo se puede añadir contenido multimedia a eventos finalizados.',
            ]);
        }

        abort_unless(
            $this->canAddEventMedia($event, $user),
            403,
        );

        $validated = $request->validate([
            'type' => [
                'required',
                Rule::in([
                    EventMedia::TYPE_CLIP,
                    EventMedia::TYPE_VOD,
                    EventMedia::TYPE_PHOTO,
                ]),
            ],
            'title' => ['nullable', 'string', 'max:160'],
            'url' => [
                'nullable',
                'required_unless:type,' . EventMedia::TYPE_PHOTO,
                'string',
                'url:http,https',
                'max:500',
            ],
            'photo' => [
                'nullable',
                'required_if:type,' . EventMedia::TYPE_PHOTO,
                'image',
                'mimes:jpg,jpeg,png,webp,gif',
                'max:10240',
            ],
        ]);

        $type = $validated['type'];
        $title = trim((string) ($validated['title'] ?? ''));
        $filePath = null;

        if ($type === EventMedia::TYPE_PHOTO) {
            $filePath = $request->file('photo')->store(
                'events/' . $event->id . '/media',
                'public',
            );

            if (is_string($filePath) && $filePath !== '') {
                app(\App\Services\FileAuditService::class)->uploaded($request->file('photo')->getClientOriginalName(), 'public', $filePath, $event, 'photo');
            }

            $parsed = [
                'provider' => EventMedia::PROVIDER_LOCAL,
                'external_id' => null,
                'url' => Storage::disk('public')->url($filePath),
            ];
        } else {
            $parsed = $this->parseEventMediaUrl(
                (string) $validated['url'],
                $type,
            );

            $alreadyExists = EventMedia::query()
                ->where('event_id', $event->id)
                ->where('url', $parsed['url'])
                ->exists();

            if ($alreadyExists) {
                throw ValidationException::withMessages([
                    'url' => 'Este enlace ya ha sido añadido al evento.',
                ]);
            }
        }

        EventMedia::query()->create([
            'event_id' => $event->id,
            'user_id' => $user->id,
            'type' => $type,
            'provider' => $parsed['provider'],
            'url' => $parsed['url'],
            'file_path' => $filePath,
            'external_id' => $parsed['external_id'],
            'title' => $title !== '' ? $title : null,
        ]);

        $message = match ($type) {
            EventMedia::TYPE_PHOTO => 'La foto se ha añadido correctamente.',
            EventMedia::TYPE_CLIP => 'El clip se ha añadido correctamente.',
            default => 'El VOD se ha añadido correctamente.',
        };

        return redirect()
            ->to(route('events.show', $event) . '#multimedia')
            ->with('media_status', $message);
    }

    /*
    |--------------------------------------------------------------------------
    | ELIMINAR MULTIMEDIA
    |--------------------------------------------------------------------------
    */

    public function destroyMedia(
        Event $event,
        EventMedia $eventMedia,
        Request $request,
    ): RedirectResponse {

        /*
        * Evitamos acceder a un medio
        * perteneciente a otro evento.
        */

        abort_unless(
            (int) $eventMedia->event_id
                === (int) $event->id,
            404
        );


        $event->loadMissing('eventStatus');

        abort_unless($event->eventStatus?->name === 'FINALIZADO', 404);

        $user =
            $request->user();


        /*
        * Puede eliminar:
        *
        * - quien añadió el contenido;
        * - admin;
        * - permiso de modificar el tipo de este evento.
        */

        abort_unless(
            $this->canDeleteEventMedia(
                $eventMedia,
                $user
            ),
            403
        );


        if ($eventMedia->isPhoto() && filled($eventMedia->file_path)) {
            app(\App\Services\FileAuditService::class)->delete('public', $eventMedia->file_path, $eventMedia, 'file_path');
        }

        $eventMedia->delete();


        return redirect()
            ->to(
                route(
                    'events.show',
                    $event
                )
                . '#multimedia'
            )
            ->with(
                'media_status',
                'El contenido multimedia se ha eliminado.'
            );
    }

    public function rouletteLockState(Event $event): JsonResponse
    {
        $room = app(CommunityRouletteService::class)->activeRoomForEvent($event);

        return response()
            ->json([
                'locked' => $room !== null,
                'room_id' => $room?->id,
            ])
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function reserve(Event $event, Request $request): RedirectResponse|JsonResponse
    {
        app(CommunityRouletteService::class)->assertEventUnlocked($event);
        $user = $request->user();
        app(RecruitmentOfficialEventEligibilityService::class)
            ->assertCanSelfRegister($user, $event, 'reservation');
        $user->loadMissing('status');

        $statusName = strtoupper(trim((string) $user->status?->name));
        $event->loadMissing('activity.activityType');
        if (! ($event->activity?->activityType?->allowsReservationStatus($user->status_id, $statusName)
            ?? in_array($statusName, ['ACTIVO', 'RESERVA', 'RECLUTA'], true))) {
            throw ValidationException::withMessages([
                'reservation' => 'Tu estado actual no permite entrar en la cola de reservas.',
            ]);
        }

        DB::transaction(function () use ($event, $user): void {
            $lockedEvent = Event::query()
                ->whereKey($event->id)
                ->with('eventStatus')
                ->lockForUpdate()
                ->firstOrFail();

            app(CommunityRouletteService::class)->assertEventUnlocked($lockedEvent);

            if (strtoupper(trim((string) $lockedEvent->eventStatus?->name)) !== 'ACTIVO') {
                throw ValidationException::withMessages([
                    'reservation' => 'Este evento ya no admite reservas.',
                ]);
            }

            $lockedEvent->loadMissing('activity.activityType');
            if (! ($lockedEvent->activity?->activityType?->allowsParticipationStatus($user->status_id) ?? true)) {
                throw ValidationException::withMessages([
                    'reservation' => 'Tu estado no puede reservar en este tipo de actividad.',
                ]);
            }

            if (! $lockedEvent->acceptsReservations()) {
                throw ValidationException::withMessages([
                    'reservation' => 'Las reservas están cerradas en este evento.',
                ]);
            }

            $alreadyAssigned = EventSlot::query()
                ->where('event_id', $lockedEvent->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->exists();

            if ($alreadyAssigned) {
                throw ValidationException::withMessages([
                    'reservation' => 'Ya estás apuntado en el ORBAT de este evento.',
                ]);
            }

            $reservation = EventReservation::query()->firstOrCreate(
                [
                    'event_id' => $lockedEvent->id,
                    'user_id' => $user->id,
                ],
                [
                    'created_by' => $user->id,
                ],
            );
            if ($reservation->wasRecentlyCreated) {
                $this->recordReservationMovement($lockedEvent, $user->id, $user->id, false, true);
            }
        });

        app(\App\Services\OrbatRealtime::class)->changed($event->id);

        if (request()->expectsJson()) {
            return $this->orbatMutationResponse($event, ['success' => true, 'message' => 'Te has añadido a la cola de reservas.']);
        }

        return redirect()
            ->to(route('events.show', $event).'#reservas')
            ->with('status', 'Te has añadido a la cola de reservas.');
    }

    public function unreserve(Event $event, Request $request): RedirectResponse|JsonResponse
    {
        app(CommunityRouletteService::class)->assertEventUnlocked($event);
        $user = $request->user();

        DB::transaction(function () use ($event, $user): void {
            $lockedEvent = Event::query()
                ->whereKey($event->id)
                ->with('eventStatus')
                ->lockForUpdate()
                ->firstOrFail();

            app(CommunityRouletteService::class)->assertEventUnlocked($lockedEvent);

            if (strtoupper(trim((string) $lockedEvent->eventStatus?->name)) !== 'ACTIVO') {
                throw ValidationException::withMessages([
                    'reservation' => 'La cola de reservas ya no puede modificarse.',
                ]);
            }

            if (EventReservation::query()
                ->where('event_id', $lockedEvent->id)
                ->where('user_id', $user->id)
                ->delete()) {
                $this->recordReservationMovement($lockedEvent, $user->id, $user->id, true, false);
            }
        });

        app(\App\Services\OrbatRealtime::class)->changed($event->id);

        if (request()->expectsJson()) {
            return $this->orbatMutationResponse($event, ['success' => true, 'message' => 'Has salido de la cola de reservas.']);
        }

        return redirect()
            ->to(route('events.show', $event).'#reservas')
            ->with('status', 'Has salido de la cola de reservas.');
    }

    public function registerSlot(Event $event, string $slotKey): RedirectResponse|JsonResponse
    {
        app(CommunityRouletteService::class)->assertEventUnlocked($event);

        $user = request()->user();
        app(RecruitmentOfficialEventEligibilityService::class)
            ->assertCanSelfRegister($user, $event, 'slot');

        $confirmation = request()->validate([
            'reservation_override' => ['nullable', 'boolean'],
            'reservation_reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $reason = trim((string) ($confirmation['reservation_reason'] ?? ''));

        DB::transaction(function () use ($event, $slotKey, $user, $confirmation, $reason): void {
            $lockedEvent = Event::query()
                ->whereKey($event->id)
                ->lockForUpdate()
                ->firstOrFail();

            app(CommunityRouletteService::class)->assertEventUnlocked($lockedEvent);

            if (! $lockedEvent->eventStatus()->where('name', 'ACTIVO')->exists()) {
                throw ValidationException::withMessages([
                    'slot' => 'Este evento no admite nuevas inscripciones.',
                ]);
            }

            $lockedEvent->loadMissing('activity.activityType');
            if (! ($lockedEvent->activity?->activityType?->allowsParticipationStatus($user->status_id) ?? true)) {
                throw ValidationException::withMessages([
                    'slot' => 'Tu estado no puede apuntarse a este tipo de actividad.',
                ]);
            }

            $orbatSlot = $this->findVisibleOrbatSlot($lockedEvent, $slotKey);

            if ($orbatSlot === null) {
                throw ValidationException::withMessages([
                    'slot' => 'El slot seleccionado no existe o no está visible.',
                ]);
            }

            $slotTypeId = (int) ($orbatSlot['slot']['slot_type_id'] ?? 0);
            $factionId = (int) ($orbatSlot['group']['faction_id'] ?? 0);

            if (
                $slotTypeId < 1
                || ! SlotType::query()
                    ->whereKey($slotTypeId)
                    ->whereHas('statuses', fn ($query) => $query->whereKey($user->status_id))
                    ->exists()
            ) {
                throw ValidationException::withMessages([
                    'slot' => 'Tu estado actual no permite ocupar este tipo de slot.',
                ]);
            }

            if ($factionId < 1) {
                throw ValidationException::withMessages([
                    'slot' => 'El grupo del slot no tiene una facción válida.',
                ]);
            }

            $targetSlot = EventSlot::query()
                ->where('event_id', $lockedEvent->id)
                ->where('slot_key', $slotKey)
                ->lockForUpdate()
                ->first();
            $currentSlot = EventSlot::query()
                ->where('event_id', $lockedEvent->id)
                ->where('user_id', $user->id)
                ->lockForUpdate()
                ->first();

            if ($targetSlot?->user_id === $user->id) {
                EventReservation::query()
                    ->where('event_id', $lockedEvent->id)
                    ->where('user_id', $user->id)
                    ->delete();

                return;
            }

            if ($targetSlot && ($targetSlot->user_id || $targetSlot->ally_id)) {
                throw ValidationException::withMessages([
                    'slot' => 'Este slot acaba de ser ocupado por otro usuario.',
                ]);
            }

            $reservationQuery = EventReservation::query()->where('event_id', $lockedEvent->id);
            $wasReserved = (clone $reservationQuery)->where('user_id', $user->id)->exists();
            // An existing occupant changing slots does not consume another vacancy.
            $requiresOverride = ! $currentSlot && ! $wasReserved
                && (clone $reservationQuery)->whereHas('user', fn ($query) => $query->whereNull('deleted_at'))->exists();
            if ($requiresOverride && (! ($confirmation['reservation_override'] ?? false) || $reason === '')) {
                throw ValidationException::withMessages([
                    'reservation_reason' => 'Hay personas en reserva. Confirma la inscripción e indica un motivo para apuntarte.',
                ]);
            }

            $targetSnapshot = [
                'slot_key' => $slotKey,
                'name' => $orbatSlot['slot']['name'] ?? 'Slot sin nombre',
                'slot_type_id' => $slotTypeId,
                'slot_group' => $orbatSlot['group']['name'] ?? 'Grupo sin nombre',
                'faction_id' => $factionId,
            ];
            $movingColor = $currentSlot?->occupantStatusColor();
            $targetArmyId = Faction::query()->whereKey($factionId)->value('army_id');
            $fromSnapshot = $currentSlot ? [
                'slot_key' => $currentSlot->slot_key,
                'name' => $currentSlot->name,
                'slot_type_id' => $currentSlot->slot_type_id,
                'slot_group' => $currentSlot->slot_group,
                'army_id' => $currentSlot->faction?->army_id,
            ] : ($wasReserved ? $this->reservationSnapshot() : null);

            if ($targetSlot) {
                if ($currentSlot) {
                    $currentSlot->forceFill([
                        'user_id' => null,
                        'ally_id' => null,
                    ])->save();
                }

                $eventSlot = $targetSlot;
                $eventSlot->retainExplicitStatusColor = true;
                $eventSlot->forceFill([
                    ...$targetSnapshot,
                    'user_id' => $user->id,
                    'ally_id' => null,
                    'status_color_snapshot' => $movingColor ?: $user->getStatusColor(),
                ])->save();
            } elseif ($currentSlot) {
                $eventSlot = $currentSlot;
                $eventSlot->forceFill([
                    ...$targetSnapshot,
                    'user_id' => $user->id,
                    'ally_id' => null,
                ])->save();
            } else {
                $eventSlot = EventSlot::query()->create([
                    'event_id' => $lockedEvent->id,
                    ...$targetSnapshot,
                    'user_id' => $user->id,
                    'ally_id' => null,
                ]);
            }

            EventSlotHistory::query()->create([
                'event_slot_id' => $eventSlot->id,
                'event_id' => $lockedEvent->id,
                'user_id' => $user->id,
                'ally_id' => null,
                'action' => $currentSlot ? 'moved' : 'assigned',
                'from_slot_key' => $fromSnapshot['slot_key'] ?? null,
                'from_slot_name' => $fromSnapshot['name'] ?? null,
                'from_slot_type_id' => $fromSnapshot['slot_type_id'] ?? null,
                'from_slot_group' => $fromSnapshot['slot_group'] ?? null,
                'from_army_id' => $fromSnapshot['army_id'] ?? null,
                'to_slot_key' => $targetSnapshot['slot_key'],
                'to_slot_name' => $targetSnapshot['name'],
                'to_slot_type_id' => $targetSnapshot['slot_type_id'],
                'to_slot_group' => $targetSnapshot['slot_group'],
                'to_army_id' => $targetArmyId,
                'changed_by_user_id' => $user->id,
                'created_at' => now(),
            ]);

            EventReservation::query()
                ->where('event_id', $lockedEvent->id)
                ->where('user_id', $user->id)
                ->delete();

            if ($requiresOverride) {
                EventComment::query()->create([
                    'event_id' => $lockedEvent->id,
                    'user_id' => $user->id,
                    'parent_id' => null,
                    'comment' => sprintf('Se apuntó a %s · %s pese a haber personas en reserva. Motivo: %s',
                        $targetSnapshot['slot_group'], $targetSnapshot['name'], $reason),
                ]);
            }
        });

        app(\App\Services\OrbatRealtime::class)->changed($event->id);

        if (request()->expectsJson()) {
            return $this->orbatMutationResponse($event, ['success' => true, 'message' => 'Tu slot se ha actualizado correctamente.']);
        }

        return redirect()
            ->to(route('events.show', $event) . '#orbat')
            ->with('status', 'Tu slot se ha actualizado correctamente.');
    }

    public function unregisterSlot(Event $event, string $slotKey, Request $request): RedirectResponse|JsonResponse
    {
        app(CommunityRouletteService::class)->assertEventUnlocked($event);

        $user = $request->user();
        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000', function (string $attribute, mixed $value, \Closure $fail): void {
                if (trim((string) $value) === '') $fail('Debes indicar un motivo para desapuntarte.');
            }],
            'reset_tactical_markings' => ['nullable', 'boolean'],
        ]);
        $reason = trim((string) ($validated['reason'] ?? ''));
        $resetTacticalMarkings = (bool) ($validated['reset_tactical_markings'] ?? false);

        DB::transaction(function () use ($event, $slotKey, $user, $reason, $resetTacticalMarkings): void {
            $lockedEvent = Event::query()
                ->whereKey($event->id)
                ->lockForUpdate()
                ->firstOrFail();

            app(CommunityRouletteService::class)->assertEventUnlocked($lockedEvent);

            if (! $lockedEvent->eventStatus()->where('name', 'ACTIVO')->exists()) {
                throw ValidationException::withMessages([
                    'slot' => 'Este evento ya no admite cambios en las inscripciones.',
                ]);
            }

            $eventSlot = EventSlot::query()
                ->where('event_id', $lockedEvent->id)
                ->where('slot_key', $slotKey)
                ->where('user_id', $user->id)
                ->with('faction')
                ->lockForUpdate()
                ->first();

            if (! $eventSlot) {
                throw ValidationException::withMessages([
                    'slot' => 'Ya no estás apuntado en este slot.',
                ]);
            }

            EventSlotHistory::query()->create([
                'event_slot_id' => $eventSlot->id,
                'event_id' => $lockedEvent->id,
                'user_id' => $user->id,
                'ally_id' => null,
                'action' => 'unassigned',
                'from_slot_key' => $eventSlot->slot_key,
                'from_slot_name' => $eventSlot->name,
                'from_slot_type_id' => $eventSlot->slot_type_id,
                'from_slot_group' => $eventSlot->slot_group,
                'from_army_id' => $eventSlot->faction?->army_id,
                'to_slot_key' => null,
                'to_slot_name' => null,
                'to_slot_type_id' => null,
                'to_slot_group' => null,
                'to_army_id' => null,
                'changed_by_user_id' => $user->id,
                'created_at' => now(),
            ]);


            if ($reason !== '') {
                EventComment::query()->create([
                    'event_id' => $lockedEvent->id,
                    'user_id' => $user->id,
                    'parent_id' => null,
                    'comment' => sprintf(
                        'Se desapuntó de %s. Motivo: %s',
                        $eventSlot->name ?: 'su slot',
                        $reason,
                    ),
                ]);
            }

            app(\App\Services\EventOrbatMarkingService::class)
                ->leaving($lockedEvent, $eventSlot, $user, $resetTacticalMarkings);

            $eventSlot->delete();
        });

        app(\App\Services\OrbatRealtime::class)->changed($event->id);

        if (request()->expectsJson()) {
            return $this->orbatMutationResponse($event, ['success' => true, 'message' => 'Te has desapuntado correctamente.']);
        }

        return redirect()
            ->to(route('events.show', $event) . '#orbat')
            ->with('status', 'Te has desapuntado correctamente.');
    }

    private function reservationSnapshot(): array
    {
        return ['slot_key' => self::RESERVATION_SLOT, 'name' => 'Reserva',
            'slot_type_id' => null, 'slot_group' => null, 'army_id' => null];
    }

    private function recordReservationMovement(Event $event, int $userId, int $actorId,
        bool $fromReservation, bool $toReservation, ?EventSlot $source = null): void
    {
        EventSlotHistory::query()->create([
            'event_id' => $event->id,
            'event_slot_id' => $source?->id,
            'user_id' => $userId,
            'action' => $toReservation ? 'reserved' : 'unreserved',
            'from_slot_key' => $fromReservation ? self::RESERVATION_SLOT : $source?->slot_key,
            'from_slot_name' => $fromReservation ? 'Reserva' : $source?->name,
            'from_slot_type_id' => $source?->slot_type_id,
            'from_slot_group' => $source?->slot_group,
            'from_army_id' => $source?->faction?->army_id,
            'to_slot_key' => $toReservation ? self::RESERVATION_SLOT : null,
            'to_slot_name' => $toReservation ? 'Reserva' : null,
            'changed_by_user_id' => $actorId,
            'created_at' => now(),
        ]);
    }

    /** Called only inside the same locked event transaction as regular moves. */
    private function moveSlotToReservation(Event $event, User $manager, array $validated): array
    {
        $type = $event->activity?->activityType;
        if ($validated['action'] !== 'move' || ! $type?->usesReservations()) {
            throw ValidationException::withMessages(['slot' => 'Este evento no admite ese movimiento a reserva.']);
        }
        $source = EventSlot::query()->where('event_id', $event->id)
            ->where('user_id', $validated['user_id'])->with('user.status', 'faction')->lockForUpdate()->first();
        if (! $source?->user || $source->user->trashed() || ! isset($validated['expected_source_slot']) ||
            $source->slot_key !== $validated['expected_source_slot']) {
            throw ValidationException::withMessages(['slot' => 'El slot de origen ha cambiado. Comprueba el ORBAT.']);
        }
        $user = $source->user;
        if (! OrbatAssignmentAccess::canAssignUser($manager, $event, $user)
            || ! $type->allowsReservationStatus($user->status_id, $user->status?->name)
            || app(RecruitmentOfficialEventEligibilityService::class)->hasPendingReserveRetutoring($user)) {
            throw ValidationException::withMessages(['slot' => 'No puedes mover a este usuario a la reserva.']);
        }
        if (EventReservation::query()->where('event_id', $event->id)->where('user_id', $user->id)->exists()) {
            throw ValidationException::withMessages(['slot' => 'El usuario ya está en reserva. Actualiza el ORBAT.']);
        }
        EventReservation::query()->create(['event_id' => $event->id, 'user_id' => $user->id, 'created_by' => $manager->id]);
        $this->recordReservationMovement($event, $user->id, $manager->id, false, true, $source);
        app(\App\Services\EventOrbatMarkingService::class)->leaving($event, $source, $user, false, $manager);
        $source->delete();
        if ((int) $manager->id !== (int) $user->id) {
            $user->notify(new EventSlotChangedNotification(event: $event, action: 'moved', changedBy: $manager,
                fromSlotName: $source->name, fromSlotGroup: $source->slot_group, toSlotName: 'Reserva'));
        }
        return ['action' => 'move', 'source_slot_key' => $source->slot_key,
            'target_slot_key' => self::RESERVATION_SLOT, 'swapped' => false,
            'message' => "{$user->nick} ha sido movido a la reserva."];
    }

    public function manageSlot(
    Event $event,
    string $slotKey,
    Request $request,
): JsonResponse|RedirectResponse {
    $manager = $request->user();

    app(CommunityRouletteService::class)->assertEventUnlocked($event);

    abort_unless(
        $this->canManageOrbat(
            $manager,
            $event,
        ),
        403,
    );

    $validated = $request->validate([
        'action' => [
            'required',
            Rule::in([
                'move',
                'clear',
                'assign',
            ]),
        ],

        'user_id' => [
            Rule::requiredIf(
                fn (): bool =>
                    $request->input('action') === 'move'
            ),
            'nullable',
            'integer',
            Rule::exists('users', 'id')
                ->whereNull('deleted_at'),
        ],
        'assignee_type' => [
            Rule::requiredIf(
                fn (): bool =>
                    $request->input('action')
                    === 'assign'
            ),
            'nullable',
            Rule::in([
                'user',
                'ally',
            ]),
        ],

        'expected_source_slot' => ['nullable', 'string', 'max:255'],
        'expected_target_user_id' => ['nullable', 'integer'],
        'expected_target_ally_id' => ['nullable', 'integer'],
        'ally_nickname' => [
            'nullable',
            'string',
            'max:80',
        ],
        'assignee_id' => [
            Rule::requiredIf(
                fn (): bool =>
                    $request->input('action')
                    === 'assign'
            ),
            'nullable',
            'integer',
        ],
    ]);

    $result = DB::transaction(function () use (
        $event,
        $slotKey,
        $validated,
        $manager,
    ): array {
        $lockedEvent = Event::query()
            ->whereKey($event->id)
            ->lockForUpdate()
            ->firstOrFail();

        app(CommunityRouletteService::class)->assertEventUnlocked($lockedEvent);

        /*
        |--------------------------------------------------------------------------
        | Comprobar que el evento permite modificar el ORBAT
        |--------------------------------------------------------------------------
        */

        if (
            ! $lockedEvent
                ->eventStatus()
                ->where('name', 'ACTIVO')
                ->exists()
        ) {
            throw ValidationException::withMessages([
                'slot' => 'El ORBAT de este evento ya no puede modificarse.',
            ]);
        }

        /*
        |--------------------------------------------------------------------------
        | Comprobar slot destino
        |--------------------------------------------------------------------------
        */

        if ($slotKey === self::RESERVATION_SLOT) {
            if ($validated['action'] === 'assign') {
                $candidate = User::query()->with('status')->find($validated['assignee_id']);
                $type = $lockedEvent->activity?->activityType;
                if ($validated['assignee_type'] !== 'user' || ! $candidate || ! $type?->usesReservations()
                    || ! OrbatAssignmentAccess::canAssignUser($manager, $lockedEvent, $candidate)
                    || ! $type->allowsReservationStatus($candidate->status_id, $candidate->status?->name)
                    || ! $type->allowsParticipationStatus($candidate->status_id)
                    || app(RecruitmentOfficialEventEligibilityService::class)->hasPendingReserveRetutoring($candidate)
                    || EventSlot::query()->where('event_id', $lockedEvent->id)->where('user_id', $candidate->id)->exists()) {
                    throw ValidationException::withMessages(['slot' => 'No puedes añadir este usuario a reserva.']);
                }
                $reservation = EventReservation::query()->firstOrCreate(
                    ['event_id' => $lockedEvent->id, 'user_id' => $candidate->id], ['created_by' => $manager->id]);
                if ($reservation->wasRecentlyCreated) {
                    $this->recordReservationMovement($lockedEvent, $candidate->id, $manager->id, false, true);
                    if ($candidate->id !== $manager->id) {
                        $candidate->notify(new EventSlotChangedNotification(event: $lockedEvent, action: 'assigned', changedBy: $manager, toSlotName: 'Reserva'));
                    }
                }
                return ['action' => 'assign', 'slot_key' => self::RESERVATION_SLOT, 'message' => "{$candidate->nick} está en reserva."];
            }
            return $this->moveSlotToReservation($lockedEvent, $manager, $validated);
        }

        $orbatSlot = $this->findVisibleOrbatSlot(
            $lockedEvent,
            $slotKey,
        );

        if ($orbatSlot === null) {
            throw ValidationException::withMessages([
                'slot' => 'El slot seleccionado no existe o no está visible.',
            ]);
        }

        $slotTypeId = (int) (
            $orbatSlot['slot']['slot_type_id'] ?? 0
        );

        $factionId = (int) (
            $orbatSlot['group']['faction_id'] ?? 0
        );

        if ($slotTypeId < 1 || $factionId < 1) {
            throw ValidationException::withMessages([
                'slot' => 'El slot seleccionado no tiene una configuración válida.',
            ]);
        }

        $targetSnapshot = [
            'slot_key' => $slotKey,

            'name' =>
                $orbatSlot['slot']['name']
                ?? 'Slot sin nombre',

            'slot_type_id' => $slotTypeId,

            'slot_group' =>
                $orbatSlot['group']['name']
                ?? 'Grupo sin nombre',

            'faction_id' => $factionId,

            'army_id' => Faction::query()
                ->whereKey($factionId)
                ->value('army_id'),
        ];

        $targetSlot = EventSlot::query()
            ->where('event_id', $lockedEvent->id)
            ->where('slot_key', $slotKey)
            ->with([
                'user',
                'ally',
                'faction',
            ])
            ->lockForUpdate()
            ->first();

        if ((array_key_exists('expected_target_user_id', $validated) && (int) $targetSlot?->user_id !== (int) $validated['expected_target_user_id'])
            || (array_key_exists('expected_target_ally_id', $validated) && (int) $targetSlot?->ally_id !== (int) $validated['expected_target_ally_id'])) {
            throw ValidationException::withMessages(['slot' => 'El slot ha cambiado. Comprueba el ORBAT antes de repetir la acción.']);
        }

        /*
        |--------------------------------------------------------------------------
        | ELIMINAR jugador del ORBAT
        |--------------------------------------------------------------------------
        */

        if ($validated['action'] === 'clear') {

            if ($targetSlot?->ally_id && ! OrbatAssignmentAccess::canAssignAlly($manager, $lockedEvent)) {
                throw ValidationException::withMessages(['slot' => 'No tienes permiso para retirar aliados del ORBAT.']);
            }
            if ($targetSlot?->user && ! OrbatAssignmentAccess::canAssignUser($manager, $lockedEvent, $targetSlot->user)) {
                throw ValidationException::withMessages(['slot' => 'No tienes permiso para modificar usuarios de este estado.']);
            }

            if (
                ! $targetSlot
                || (
                    ! $targetSlot->user_id
                    && ! $targetSlot->ally_id
                )
            ) {
                return [
                    'action' => 'clear',
                    'slot_key' => $slotKey,
                    'message' => 'El slot ya estaba libre.',
                ];
            }

            /*
            * Guardamos el usuario antes de eliminar
            * el registro EventSlot.
            *
            * Si es un aliado externo, será null y
            * simplemente no habrá notificación.
            */
            $removedUser = $targetSlot->user;

            $removedName =
                $removedUser?->nick
                ?? $targetSlot->ally?->name
                ?? 'el jugador';

            $this->recordSlotUnassignment(
                $targetSlot,
                $manager->id,
            );

            /*
            * Si hemos eliminado a un usuario SQA
            * y no es el propio administrador,
            * le notificamos.
            */
            if (
                $removedUser
                && (int) $removedUser->id
                    !== (int) $manager->id
            ) {
                $removedUser->notify(
                    new EventSlotChangedNotification(
                        event: $lockedEvent,
                        action: 'removed',
                        changedBy: $manager,

                        fromSlotName:
                            $targetSlot->name,

                        fromSlotGroup:
                            $targetSlot->slot_group,
                    )
                );
            }

            $targetSlot->delete();

            return [
                'action' => 'clear',
                'slot_key' => $slotKey,
                'message' =>
                    "{$removedName} ha sido eliminado del ORBAT.",
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | ASIGNAR manualmente miembro / aliado
        |--------------------------------------------------------------------------
        */

        if ($validated['action'] === 'assign') {

            /*
            * Solo permitimos asignar sobre un slot libre.
            *
            * Si está ocupado, primero se elimina con la X.
            */

            if (
                $targetSlot
                && (
                    $targetSlot->user_id
                    || $targetSlot->ally_id
                )
            ) {
                throw ValidationException::withMessages([
                    'slot' =>
                        'Ese slot ya está ocupado. '
                        .'Vacía primero el slot antes de asignar otro jugador.',
                ]);
            }


            $assigneeType =
                (string) $validated[
                    'assignee_type'
                ];

            $assigneeId =
                (int) $validated[
                    'assignee_id'
                ];


            /*
            |--------------------------------------------------------------------------
            | Resolver ocupante
            |--------------------------------------------------------------------------
            */

            $assignedUser = null;

            $assignedAlly = null;
            $wasReserved = false;



            /*
            |--------------------------------------------------------------------------
            | Miembro SQA
            |--------------------------------------------------------------------------
            */

            if ($assigneeType === 'user') {

                $assignedUser =
                    User::query()
                        ->whereKey($assigneeId)
                        ->first();

                if (! $assignedUser) {
                    throw ValidationException::withMessages([
                        'slot' =>
                            'El usuario seleccionado no existe.',
                    ]);
                }

                if (! OrbatAssignmentAccess::canAssignUser($manager, $lockedEvent, $assignedUser)) {
                    throw ValidationException::withMessages(['slot' => 'No tienes permiso para asignar usuarios de este estado al ORBAT.']);
                }

                if (
                    app(RecruitmentOfficialEventEligibilityService::class)
                        ->hasPendingReserveRetutoring($assignedUser)
                ) {
                    throw ValidationException::withMessages([
                        'slot' => "{$assignedUser->nick} tiene una retutoría de reincorporación pendiente y no puede ser asignado a ningún evento hasta que Tutores la resuelva.",
                    ]);
                }


                /*
                * Un miembro solo puede estar una vez en el ORBAT.
                *
                * Si ya está apuntado, para cambiarlo de sitio
                * utilizamos el sistema existente de arrastrar.
                */

                $alreadyAssigned =
                    EventSlot::query()
                        ->where(
                            'event_id',
                            $lockedEvent->id
                        )
                        ->where(
                            'user_id',
                            $assignedUser->id
                        )
                        ->lockForUpdate()
                        ->exists();

                if ($alreadyAssigned) {
                    throw ValidationException::withMessages([
                        'slot' =>
                            "{$assignedUser->nick} ya está en el ORBAT. "
                            .'Puedes moverlo arrastrándolo a otro slot.',
                    ]);
                }
                $wasReserved = EventReservation::query()->where('event_id', $lockedEvent->id)
                    ->where('user_id', $assignedUser->id)->exists();
                if (isset($validated['expected_source_slot']) &&
                    ($validated['expected_source_slot'] !== self::RESERVATION_SLOT || ! $wasReserved)) {
                    throw ValidationException::withMessages(['slot' => 'La reserva ha cambiado. Comprueba el ORBAT antes de repetir la acción.']);
                }

            }


            /*
            |--------------------------------------------------------------------------
            | Aliado
            |--------------------------------------------------------------------------
            |
            | Un mismo aliado puede ocupar varios slots.
            |
            | Ejemplo:
            |
            | ARMADOS
            | ARMADOS
            | ARMADOS
            | ARMADOS
            | ARMADOS
            |
            */

            else {

                if (! OrbatAssignmentAccess::canAssignAlly($manager, $lockedEvent)) {
                    throw ValidationException::withMessages(['slot' => 'No tienes permiso para asignar aliados al ORBAT.']);
                }

                $assignedAlly =
                    Ally::query()
                        ->whereKey($assigneeId)
                        ->first();

                if (! $assignedAlly) {
                    throw ValidationException::withMessages([
                        'slot' =>
                            'El aliado seleccionado no existe.',
                    ]);
                }
            }


            /*
            |--------------------------------------------------------------------------
            | Crear / reutilizar EventSlot
            |--------------------------------------------------------------------------
            */

            $assignmentData = [
                'slot_key' =>
                    $targetSnapshot['slot_key'],

                'name' =>
                    $targetSnapshot['name'],

                'slot_type_id' =>
                    $targetSnapshot['slot_type_id'],

                'slot_group' =>
                    $targetSnapshot['slot_group'],

                'faction_id' =>
                    $targetSnapshot['faction_id'],

                'user_id' =>
                    $assignedUser?->id,

                'ally_id' =>
                    $assignedAlly?->id,

                'ally_nickname' => $assignedAlly
                    ? (trim((string) ($validated['ally_nickname'] ?? '')) ?: null)
                    : null,
            ];


            /*
            * Puede existir un EventSlot vacío.
            */

            if ($targetSlot) {

                $targetSlot
                    ->forceFill(
                        $assignmentData
                    )
                    ->save();

                $eventSlot =
                    $targetSlot;
            }

            /*
            * Si todavía no existe registro,
            * lo creamos.
            */

            else {

                $eventSlot =
                    EventSlot::query()
                        ->create([
                            'event_id' =>
                                $lockedEvent->id,

                            ...$assignmentData,
                        ]);
            }


            if (
                $assignedAlly
                && ! $lockedEvent->multiclans
            ) {
                $lockedEvent->forceFill([
                    'multiclans' => true,
                ])->save();
            }


            /*
            |--------------------------------------------------------------------------
            | Historial
            |--------------------------------------------------------------------------
            */

            EventSlotHistory::query()->create([
                'event_slot_id' =>
                    $eventSlot->id,

                'event_id' =>
                    $lockedEvent->id,

                'user_id' =>
                    $assignedUser?->id,

                'ally_id' =>
                    $assignedAlly?->id,

                'action' =>
                    'assigned',

                'from_slot_key' =>
                    $wasReserved ? self::RESERVATION_SLOT : null,

                'from_slot_name' =>
                    $wasReserved ? 'Reserva' : null,

                'from_slot_type_id' =>
                    null,

                'from_slot_group' =>
                    null,

                'from_army_id' =>
                    null,

                'to_slot_key' =>
                    $targetSnapshot['slot_key'],

                'to_slot_name' =>
                    $targetSnapshot['name'],

                'to_slot_type_id' =>
                    $targetSnapshot[
                        'slot_type_id'
                    ],

                'to_slot_group' =>
                    $targetSnapshot[
                        'slot_group'
                    ],

                'to_army_id' =>
                    $targetSnapshot[
                        'army_id'
                    ],

                'changed_by_user_id' =>
                    $manager->id,

                'created_at' =>
                    now(),
            ]);


            if ($assignedUser) {
                EventReservation::query()
                    ->where('event_id', $lockedEvent->id)
                    ->where('user_id', $assignedUser->id)
                    ->delete();
            }

            /*
            |--------------------------------------------------------------------------
            | Notificación al miembro
            |--------------------------------------------------------------------------
            |
            | Los aliados son clanes y no tienen cuenta,
            | por lo que solo notificamos a miembros SQA.
            */

            if (
                $assignedUser
                && (int) $assignedUser->id
                    !== (int) $manager->id
            ) {
                $assignedUser->notify(
                    new EventSlotChangedNotification(
                        event:
                            $lockedEvent,

                        action:
                            'assigned',

                        changedBy:
                            $manager,

                        toSlotName:
                            $targetSnapshot[
                                'name'
                            ],

                        toSlotGroup:
                            $targetSnapshot[
                                'slot_group'
                            ],
                    )
                );
            }


            $assignedName =
                $assignedUser?->nick
                ?? $assignedAlly?->name
                ?? 'Jugador';


            return [
                'action' =>
                    'assign',

                'slot_key' =>
                    $slotKey,

                'message' =>
                    "{$assignedName} ha sido asignado al slot correctamente.",
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | MOVER jugador
        |--------------------------------------------------------------------------
        */

        $userId = (int) $validated['user_id'];

        /*
         * Buscamos el slot actual del jugador que estamos arrastrando.
         */
        $sourceSlot = EventSlot::query()
            ->where('event_id', $lockedEvent->id)
            ->where('user_id', $userId)
            ->with([
                'user',
                'faction',
            ])
            ->lockForUpdate()
            ->first();

        if (! $sourceSlot) {
            throw ValidationException::withMessages([
                'slot' => 'El jugador ya no se encuentra en el ORBAT.',
            ]);
        }

        if (! $sourceSlot->user || ! OrbatAssignmentAccess::canAssignUser($manager, $lockedEvent, $sourceSlot->user)) {
            throw ValidationException::withMessages(['slot' => 'No tienes permiso para mover usuarios de este estado.']);
        }
        if ($targetSlot?->user && ! OrbatAssignmentAccess::canAssignUser($manager, $lockedEvent, $targetSlot->user)) {
            throw ValidationException::withMessages(['slot' => 'No tienes permiso para intercambiar usuarios de este estado.']);
        }

        /*
         * Lo hemos soltado encima de su propio slot.
         */
        if (isset($validated['expected_source_slot']) && $sourceSlot->slot_key !== $validated['expected_source_slot']) {
            throw ValidationException::withMessages(['slot' => 'El ORBAT ha cambiado. Comprueba los slots antes de repetir el movimiento.']);
        }

        if ($sourceSlot->slot_key === $slotKey) {
            return [
                'action' => 'move',
                'source_slot_key' => $sourceSlot->slot_key,
                'target_slot_key' => $slotKey,
                'swapped' => false,
                'message' => 'El jugador ya ocupa ese slot.',
            ];
        }

        /*
         * De momento no intercambiamos usuarios SQA
         * directamente con aliados externos.
         */
        if ($targetSlot?->ally_id) {
            throw ValidationException::withMessages([
                'slot' => 'No puedes intercambiar un usuario con un aliado externo. Vacía primero ese slot.',
            ]);
        }

        $sourceSnapshot = [
            'slot_key' => $sourceSlot->slot_key,
            'name' => $sourceSlot->name,
            'slot_type_id' => $sourceSlot->slot_type_id,
            'slot_group' => $sourceSlot->slot_group,
            'faction_id' => $sourceSlot->faction_id,
            'army_id' => $sourceSlot->faction?->army_id,
        ];

        $draggedUser = $sourceSlot->user;

        $draggedUserName =
            $draggedUser?->nick
            ?? 'Usuario';

        /*
        |--------------------------------------------------------------------------
        | DESTINO OCUPADO → INTERCAMBIO
        |--------------------------------------------------------------------------
        */

        $sourceColor = $sourceSlot->occupantStatusColor();

        if ($targetSlot?->user_id) {
            $targetUserId = (int) $targetSlot->user_id;

            $targetUser = $targetSlot->user;

            $targetUserName =
                $targetUser?->nick
                ?? 'Usuario';

            /*
             * Intercambiamos únicamente los ocupantes.
             *
             * Los registros EventSlot permanecen vinculados
             * a sus respectivos slots.
             */
            $targetColor = $targetSlot->occupantStatusColor();

            // MySQL enforces one user per event. Release the source temporarily
            // inside the transaction, then write both final model changes.
            DB::table('event_slots')->where('id', $sourceSlot->id)->update(['user_id' => null]);
            $sourceSlot->retainExplicitStatusColor = true;
            $targetSlot->retainExplicitStatusColor = true;
            $targetSlot->forceFill([
                'status_color_snapshot' => $sourceColor,
                'user_id' => $userId,
                'ally_id' => null,
            ])->save();

            $sourceSlot->forceFill([
                'status_color_snapshot' => $targetColor,
                'user_id' => $targetUserId,
                'ally_id' => null,
            ])->save();

            /*
             * Historial del jugador arrastrado.
             */
            $this->recordSlotMovement(
                eventSlot: $targetSlot,
                eventId: $lockedEvent->id,
                userId: $userId,
                from: $sourceSnapshot,
                to: $targetSnapshot,
                changedByUserId: $manager->id,
            );

            /*
             * Historial del jugador que estaba en el destino.
             */
            $this->recordSlotMovement(
                eventSlot: $sourceSlot,
                eventId: $lockedEvent->id,
                userId: $targetUserId,
                from: $targetSnapshot,
                to: $sourceSnapshot,
                changedByUserId: $manager->id,
            );

            /*
            |--------------------------------------------------------------------------
            | Notificar al usuario arrastrado
            |--------------------------------------------------------------------------
            */

            if (
                $draggedUser
                && (int) $draggedUser->id
                    !== (int) $manager->id
            ) {
                $draggedUser->notify(
                    new EventSlotChangedNotification(
                        event: $lockedEvent,
                        action: 'moved',
                        changedBy: $manager,

                        fromSlotName:
                            $sourceSnapshot['name'],

                        fromSlotGroup:
                            $sourceSnapshot['slot_group'],

                        toSlotName:
                            $targetSnapshot['name'],

                        toSlotGroup:
                            $targetSnapshot['slot_group'],
                    )
                );
            }


            /*
            |--------------------------------------------------------------------------
            | Notificar al usuario que ocupaba el destino
            |--------------------------------------------------------------------------
            */

            if (
                $targetUser
                && (int) $targetUser->id
                    !== (int) $manager->id
            ) {
                $targetUser->notify(
                    new EventSlotChangedNotification(
                        event: $lockedEvent,
                        action: 'moved',
                        changedBy: $manager,

                        fromSlotName:
                            $targetSnapshot['name'],

                        fromSlotGroup:
                            $targetSnapshot['slot_group'],

                        toSlotName:
                            $sourceSnapshot['name'],

                        toSlotGroup:
                            $sourceSnapshot['slot_group'],
                    )
                );
            }

            return [
                'action' => 'move',
                'source_slot_key' => $sourceSnapshot['slot_key'],
                'target_slot_key' => $targetSnapshot['slot_key'],
                'swapped' => true,

                'message' =>
                    "{$draggedUserName} y {$targetUserName} han intercambiado sus slots.",
            ];
        }

        /*
        |--------------------------------------------------------------------------
        | DESTINO LIBRE
        |--------------------------------------------------------------------------
        */

        /*
         * Puede existir un EventSlot vacío.
         */
        if ($targetSlot) {
            $sourceSlot->forceFill([
                'user_id' => null,
                'ally_id' => null,
            ])->save();

            $targetSlot->forceFill([
                'status_color_snapshot' => $sourceColor,
                'user_id' => $userId,
                'ally_id' => null,
            ])->save();

            $newEventSlot = $targetSlot;
        }

        /*
         * Si el destino no tiene registro EventSlot,
         * movemos directamente el registro actual.
         */
        else {
            $sourceSlot->forceFill([
                'slot_key' => $targetSnapshot['slot_key'],
                'name' => $targetSnapshot['name'],
                'slot_type_id' => $targetSnapshot['slot_type_id'],
                'slot_group' => $targetSnapshot['slot_group'],
                'faction_id' => $targetSnapshot['faction_id'],
                'user_id' => $userId,
                'ally_id' => null,
            ])->save();

            $newEventSlot = $sourceSlot;
        }

        $this->recordSlotMovement(
            eventSlot: $newEventSlot,
            eventId: $lockedEvent->id,
            userId: $userId,
            from: $sourceSnapshot,
            to: $targetSnapshot,
            changedByUserId: $manager->id,
        );

        if (
            $draggedUser
            && (int) $draggedUser->id
                !== (int) $manager->id
        ) {
            $draggedUser->notify(
                new EventSlotChangedNotification(
                    event: $lockedEvent,
                    action: 'moved',
                    changedBy: $manager,

                    fromSlotName:
                        $sourceSnapshot['name'],

                    fromSlotGroup:
                        $sourceSnapshot['slot_group'],

                    toSlotName:
                        $targetSnapshot['name'],

                    toSlotGroup:
                        $targetSnapshot['slot_group'],
                )
            );
        }

        return [
            'action' => 'move',
            'source_slot_key' => $sourceSnapshot['slot_key'],
            'target_slot_key' => $targetSnapshot['slot_key'],
            'swapped' => false,

            'message' =>
                "{$draggedUserName} ha sido movido correctamente.",
        ];
    });

    /*
    |--------------------------------------------------------------------------
    | Respuesta AJAX
    |--------------------------------------------------------------------------
    */

    app(\App\Services\OrbatRealtime::class)->changed($event->id);
    if ($request->expectsJson()) {
        return $this->orbatMutationResponse($event, [
            'success' => true,
            ...$result,
        ]);
    }

    /*
     * Permitimos también que funcione sin JavaScript.
     */
    return redirect()
        ->route('events.show', $event)
        ->with(
            'status',
            $result['message']
                ?? 'El ORBAT se ha actualizado correctamente.',
        );
}
    public function storeComment(
        Event $event,
        Request $request,
    ): RedirectResponse {
        /*
        |--------------------------------------------------------------------------
        | El evento debe ser público
        |--------------------------------------------------------------------------
        */

        abort_unless(
            $event
                ->eventStatus()
                ->whereIn('name', [
                    'ACTIVO',
                    'FINALIZADO',
                ])
                ->exists(),
            404,
        );


        /*
        |--------------------------------------------------------------------------
        | Validación
        |--------------------------------------------------------------------------
        */

        $validated = $request->validate([
            'comment' => [
                'required',
                'string',
                'max:5000',
            ],

            'parent_id' => [
                'nullable',
                'integer',

                Rule::exists(
                    'event_comments',
                    'id'
                )->where(
                    fn ($query) => $query
                        ->where(
                            'event_id',
                            $event->id
                        )
                        ->whereNull('deleted_at')
                ),
            ],
        ]);


        /*
        |--------------------------------------------------------------------------
        | Crear comentario
        |--------------------------------------------------------------------------
        */

        $comment = EventComment::create([
            'event_id' => $event->id,
            'user_id' => $request->user()->id,
            'parent_id' => $validated['parent_id'] ?? null,
            'comment' => $validated['comment'],
        ]);

        if ($comment->parent_id !== null) {
            $parentComment = EventComment::query()
                ->with('user')
                ->find($comment->parent_id);

            if (
                $parentComment?->user
                && $parentComment->user_id !== $request->user()->id
            ) {
                $parentComment->user->notify(
                    new EventCommentReplyNotification(
                        $comment
                    )
                );
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Volver directamente a comentarios
        |--------------------------------------------------------------------------
        */

        return redirect()
            ->to(
                route(
                    'events.show',
                    $event
                ) . '#comentarios'
            )
            ->with(
                'comment_status',
                isset($validated['parent_id'])
                    ? 'Tu respuesta se ha publicado correctamente.'
                    : 'Tu comentario se ha publicado correctamente.'
            );
    }

    public function updateComment(
        Event $event,
        EventComment $eventComment,
        Request $request,
    ): RedirectResponse {
        abort_unless(
            $event->eventStatus()->whereIn('name', ['ACTIVO', 'FINALIZADO'])->exists(),
            404,
        );
        abort_unless((int) $eventComment->event_id === (int) $event->id, 404);
        abort_unless((int) $eventComment->user_id === (int) $request->user()->id, 403);

        $validated = $request->validate([
            'comment' => ['required', 'string', 'max:5000'],
        ]);

        $eventComment->update([
            'comment' => $validated['comment'],
        ]);

        return redirect()
            ->to(route('events.show', $event).'#comentarios')
            ->with('comment_status', 'Tu comentario se ha actualizado correctamente.');
    }

    public function destroyComment(
        Event $event,
        EventComment $eventComment,
        Request $request,
    ): RedirectResponse {
        abort_unless(
            $event->eventStatus()->whereIn('name', ['ACTIVO', 'FINALIZADO'])->exists(),
            404,
        );

        abort_unless((int) $eventComment->event_id === (int) $event->id, 404);

        Gate::forUser($request->user())->authorize('delete', $eventComment);

        $hadReplies = $eventComment->replies()->exists();
        $eventComment->delete();

        return redirect()
            ->to(route('events.show', $event).'#comentarios')
            ->with(
                'comment_status',
                $hadReplies
                    ? 'El comentario y sus respuestas se han eliminado correctamente.'
                    : 'El comentario se ha eliminado correctamente.'
            );
    }

    /**
     * @return array{group: array<string, mixed>, slot: array<string, mixed>}|null
     */
    private function findVisibleOrbatSlot(Event $event, string $slotKey): ?array
    {
        foreach ($event->orbat['groups'] ?? [] as $group) {
            if (! (bool) ($group['visible'] ?? true)) {
                continue;
            }

            foreach ($group['slots'] ?? [] as $slot) {
                if (
                    (bool) ($slot['visible'] ?? true)
                    && hash_equals((string) ($slot['slot_key'] ?? ''), $slotKey)
                ) {
                    return compact('group', 'slot');
                }
            }
        }

        return null;
    }

    /*
    |--------------------------------------------------------------------------
    | PERMISOS MULTIMEDIA
    |--------------------------------------------------------------------------
    */

    private function canAddEventMedia(
        Event $event,
        ?User $user,
    ): bool {

        if (! $user) {
            return false;
        }


        /*
        * Multimedia únicamente cuando
        * el evento ha finalizado.
        */

        if (
            $event->eventStatus?->name
            !== 'FINALIZADO'
        ) {
            return false;
        }


        /*
        * Cualquier miembro ACTIVO puede aportar multimedia al finalizar.
        */

        $user->loadMissing('status');

        return $user->hasRole('admin')
            || strtoupper(trim((string) $user->status?->name)) === 'ACTIVO';
    }

    /*
    |--------------------------------------------------------------------------
    | ANALIZAR URL MULTIMEDIA
    |--------------------------------------------------------------------------
    |
    | Devuelve:
    |
    | [
    |     'provider'    => 'youtube' | 'twitch',
    |     'external_id' => '...',
    |     'url'         => URL normalizada,
    | ]
    |
    */

    private function parseEventMediaUrl(
        string $url,
        string $type,
    ): array {

        $url =
            trim($url);

        $host =
            strtolower(
                (string) parse_url(
                    $url,
                    PHP_URL_HOST
                )
            );

        $host =
            preg_replace(
                '/^(www\.|m\.)/',
                '',
                $host
            );

        $path =
            trim(
                (string) parse_url(
                    $url,
                    PHP_URL_PATH
                ),
                '/'
            );

        $segments =
            array_values(
                array_filter(
                    explode(
                        '/',
                        $path
                    ),
                    fn (string $value): bool =>
                        $value !== ''
                )
            );


        /*
        |--------------------------------------------------------------------------
        | YOUTUBE
        |--------------------------------------------------------------------------
        */

        if (
            in_array(
                $host,
                [
                    'youtube.com',
                    'youtu.be',
                    'youtube-nocookie.com',
                ],
                true
            )
        ) {
            $videoId = null;


            /*
            * youtu.be/VIDEO_ID
            */

            if (
                $host === 'youtu.be'
            ) {
                $videoId =
                    $segments[0]
                    ?? null;
            }


            /*
            * youtube.com/watch?v=VIDEO_ID
            */

            elseif (
                ($segments[0] ?? null)
                === 'watch'
            ) {
                parse_str(
                    (string) parse_url(
                        $url,
                        PHP_URL_QUERY
                    ),
                    $query
                );

                $videoId =
                    $query['v']
                    ?? null;
            }


            /*
            * youtube.com/shorts/VIDEO_ID
            *
            * youtube.com/embed/VIDEO_ID
            *
            * youtube.com/live/VIDEO_ID
            */

            elseif (
                in_array(
                    $segments[0] ?? null,
                    [
                        'shorts',
                        'embed',
                        'live',
                    ],
                    true
                )
            ) {
                $videoId =
                    $segments[1]
                    ?? null;
            }


            /*
            * Los enlaces /clip/ nativos de YouTube
            * necesitan información adicional para
            * construir correctamente el reproductor.
            */

            elseif (
                ($segments[0] ?? null)
                === 'clip'
            ) {
                throw ValidationException::withMessages([
                    'url' =>
                        'Para YouTube utiliza el enlace del vídeo asociado al clip.',
                ]);
            }


            /*
            * Validar ID.
            */

            if (
                ! is_string($videoId)
                || ! preg_match(
                    '/^[A-Za-z0-9_-]{11}$/',
                    $videoId
                )
            ) {
                throw ValidationException::withMessages([
                    'url' =>
                        'No se ha podido reconocer el vídeo de YouTube.',
                ]);
            }


            return [
                'provider' =>
                    EventMedia::PROVIDER_YOUTUBE,

                'external_id' =>
                    $videoId,

                /*
                * Guardamos siempre una URL
                * canónica.
                */

                'url' =>
                    'https://www.youtube.com/watch?v='
                    . $videoId,
            ];
        }


        /*
        |--------------------------------------------------------------------------
        | TWITCH
        |--------------------------------------------------------------------------
        */

        if (
            in_array(
                $host,
                [
                    'twitch.tv',
                    'clips.twitch.tv',
                ],
                true
            )
        ) {

            /*
            |--------------------------------------------------------------------------
            | CLIP
            |--------------------------------------------------------------------------
            |
            | Formatos:
            |
            | clips.twitch.tv/SLUG
            |
            | twitch.tv/CANAL/clip/SLUG
            |
            */

            $clipSlug = null;


            if (
                $host
                === 'clips.twitch.tv'
            ) {
                $clipSlug =
                    $segments[0]
                    ?? null;
            }


            elseif (
                isset(
                    $segments[1],
                    $segments[2]
                )
                && strtolower(
                    $segments[1]
                ) === 'clip'
            ) {
                $clipSlug =
                    $segments[2];
            }


            if (
                filled($clipSlug)
            ) {

                if (
                    $type
                    !== EventMedia::TYPE_CLIP
                ) {
                    throw ValidationException::withMessages([
                        'url' =>
                            'Este enlace de Twitch corresponde a un clip, no a un VOD.',
                    ]);
                }


                if (
                    ! preg_match(
                        '/^[A-Za-z0-9_-]+$/',
                        $clipSlug
                    )
                ) {
                    throw ValidationException::withMessages([
                        'url' =>
                            'El enlace del clip de Twitch no es válido.',
                    ]);
                }


                return [
                    'provider' =>
                        EventMedia::PROVIDER_TWITCH,

                    'external_id' =>
                        $clipSlug,

                    'url' =>
                        'https://clips.twitch.tv/'
                        . $clipSlug,
                ];
            }


            /*
            |--------------------------------------------------------------------------
            | VOD
            |--------------------------------------------------------------------------
            |
            | twitch.tv/videos/123456789
            |
            */

            if (
                ($segments[0] ?? null)
                === 'videos'
            ) {

                if (
                    $type
                    !== EventMedia::TYPE_VOD
                ) {
                    throw ValidationException::withMessages([
                        'url' =>
                            'Este enlace de Twitch corresponde a un VOD, no a un clip.',
                    ]);
                }


                $videoId =
                    $segments[1]
                    ?? null;


                if (
                    ! is_string($videoId)
                    || ! ctype_digit(
                        $videoId
                    )
                ) {
                    throw ValidationException::withMessages([
                        'url' =>
                            'El enlace del VOD de Twitch no es válido.',
                    ]);
                }


                return [
                    'provider' =>
                        EventMedia::PROVIDER_TWITCH,

                    'external_id' =>
                        $videoId,

                    'url' =>
                        'https://www.twitch.tv/videos/'
                        . $videoId,
                ];
            }
        }


        /*
        |--------------------------------------------------------------------------
        | Proveedor no soportado
        |--------------------------------------------------------------------------
        */

        throw ValidationException::withMessages([
            'url' =>
                'Solo se admiten enlaces de YouTube o Twitch.',
        ]);
    }

    private function canModerateEventMedia(
        Event $event,
        ?User $user,
    ): bool {

        if (! $user) {
            return false;
        }

        $event->loadMissing('eventStatus');

        if (strtoupper(trim((string) $event->eventStatus?->name)) !== 'FINALIZADO') {
            return false;
        }

        return
            $user->hasRole('admin')
            || $user->can(
                'update',
                $event
            );
    }


    private function canDeleteEventMedia(
        EventMedia $eventMedia,
        ?User $user,
    ): bool {

        if (! $user) {
            return false;
        }

        $eventMedia->loadMissing('event.eventStatus');

        if (strtoupper(trim((string) $eventMedia->event?->eventStatus?->name)) !== 'FINALIZADO') {
            return false;
        }

        /*
        * Propietario.
        */

        if (
            (int) $eventMedia->user_id
            === (int) $user->id
        ) {
            return true;
        }


        /*
        * Moderador.
        */

        $eventMedia->loadMissing('event.activity');

        return $this
            ->canModerateEventMedia(
                $eventMedia->event,
                $user
            );
    }

    private function canManageOrbat(
        ?User $user,
        Event $event,
    ): bool {
        return OrbatAssignmentAccess::hasAny($user, $event);
    }

    private function recordSlotUnassignment(
        EventSlot $eventSlot,
        int $changedByUserId,
    ): void {
        $eventSlot->loadMissing('faction');

        EventSlotHistory::query()->create([
            'event_slot_id' => $eventSlot->id,

            'event_id' => $eventSlot->event_id,

            'user_id' => $eventSlot->user_id,

            'ally_id' => $eventSlot->ally_id,

            'action' => 'unassigned',

            'from_slot_key' =>
                $eventSlot->slot_key,

            'from_slot_name' =>
                $eventSlot->name,

            'from_slot_type_id' =>
                $eventSlot->slot_type_id,

            'from_slot_group' =>
                $eventSlot->slot_group,

            'from_army_id' =>
                $eventSlot->faction?->army_id,

            'to_slot_key' => null,

            'to_slot_name' => null,

            'to_slot_type_id' => null,

            'to_slot_group' => null,

            'to_army_id' => null,

            'changed_by_user_id' =>
                $changedByUserId,

            'created_at' => now(),
        ]);
    }
    private function recordSlotMovement(
        EventSlot $eventSlot,
        int $eventId,
        int $userId,
        array $from,
        array $to,
        int $changedByUserId,
    ): void {
        EventSlotHistory::query()->create([
            'event_slot_id' => $eventSlot->id,

            'event_id' => $eventId,

            'user_id' => $userId,

            'ally_id' => null,

            'action' => 'moved',

            'from_slot_key' =>
                $from['slot_key'] ?? null,

            'from_slot_name' =>
                $from['name'] ?? null,

            'from_slot_type_id' =>
                $from['slot_type_id'] ?? null,

            'from_slot_group' =>
                $from['slot_group'] ?? null,

            'from_army_id' =>
                $from['army_id'] ?? null,

            'to_slot_key' =>
                $to['slot_key'] ?? null,

            'to_slot_name' =>
                $to['name'] ?? null,

            'to_slot_type_id' =>
                $to['slot_type_id'] ?? null,

            'to_slot_group' =>
                $to['slot_group'] ?? null,

            'to_army_id' =>
                $to['army_id'] ?? null,

            'changed_by_user_id' =>
                $changedByUserId,

            'created_at' => now(),
        ]);
    }
    private function setVisibleOccupiedSlotsCount(
        iterable $events
    ): void {
        foreach ($events as $event) {
            $event->ensureOrbatSlotKeys();

            /*
            |--------------------------------------------------------------------------
            | Slot keys visibles del ORBAT
            |--------------------------------------------------------------------------
            */

            $visibleSlotKeys = collect(
                $event->orbat['groups'] ?? []
            )
                ->filter(
                    fn (array $group): bool =>
                        (bool) (
                            $group['visible']
                            ?? true
                        )
                )
                ->flatMap(
                    fn (array $group) =>
                        collect(
                            $group['slots']
                            ?? []
                        )
                            ->filter(
                                fn (array $slot): bool =>
                                    (bool) (
                                        $slot['visible']
                                        ?? true
                                    )
                            )
                            ->pluck('slot_key')
                )
                ->filter()
                ->map(
                    fn ($slotKey): string =>
                        (string) $slotKey
                )
                ->unique()
                ->values();


            /*
            |--------------------------------------------------------------------------
            | Slots visibles realmente ocupados
            |--------------------------------------------------------------------------
            */

            $visibleOccupiedSlotsCount =
                $event->slots
                    ->filter(
                        fn (EventSlot $slot): bool =>
                            $visibleSlotKeys->contains(
                                (string) $slot->slot_key
                            )
                            && (
                                $slot->user_id !== null
                                || $slot->ally_id !== null
                            )
                    )
                    ->pluck('slot_key')
                    ->map(
                        fn ($slotKey): string =>
                            (string) $slotKey
                    )
                    ->unique()
                    ->count();


            /*
            |--------------------------------------------------------------------------
            | Atributo temporal para la tarjeta
            |--------------------------------------------------------------------------
            */

            $event->setAttribute(
                'visible_occupied_slots_count',
                $visibleOccupiedSlotsCount
            );
        }
    }
}
