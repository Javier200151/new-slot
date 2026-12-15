            @php
                $markingsReady = \Illuminate\Support\Facades\Schema::hasTable('event_orbat_markings');
                $markingService = app(\App\Services\EventOrbatMarkingService::class);
                $savedMarkings = $markingsReady ? $markingService->markings($event) : [];
                $savedGroupSettings = $markingsReady ? $markingService->groupSettings($event) : [];
                $viewer = auth()->user();
                $groupPermissions = $markingsReady
                    ? $markingService->permissionsForGroups($event, $viewer, $visibleOrbatGroups->map(fn ($g) => (string) ($g['name'] ?? 'Grupo sin nombre'))->all())
                    : [];
                $hasMarkingCards = false;
                foreach ($visibleOrbatGroups as $markingGroup) {
                    $groupCanEdit = $groupPermissions[(string) ($markingGroup['name'] ?? 'Grupo sin nombre')] ?? false;
                    $groupHasSaved = isset($savedGroupSettings[(string) ($markingGroup['name'] ?? '')])
                        || collect($markingGroup['slots'] ?? [])->contains(fn ($s) => isset($savedMarkings[$s['slot_key'] ?? '']));
                    if (($groupCanEdit || $groupHasSaved) && collect($markingGroup['slots'] ?? [])->isNotEmpty()) { $hasMarkingCards = true; break; }
                }
            @endphp
            <section
                id="orbat"
                class="event-detail__section event-detail__orbat"
                aria-labelledby="event-orbat-title"
                data-orbat
                data-orbat-fragment-url="{{ route('events.orbat.fragment', $event) }}"
                data-csrf-token="{{ csrf_token() }}"
                @if($event->eventStatus?->name === 'ACTIVO' && app(\App\Services\OrbatRealtime::class)->enabled())
                    data-orbat-realtime="{{ $event->id }}"
                    data-reverb-key="{{ config('orbat_realtime.key') }}"
                    data-reverb-url="{{ config('orbat_realtime.public_url') }}"
                @endif
            >
                <header class="event-orbat__titlebar">
                    <span id="event-orbat-title">ORBAT</span>
                    @if($hasMarkingCards)
                        <button type="button" data-orbat-flip-all aria-pressed="false" class="orbat-flip-all">Ver todas las numeraciones y colores</button>
                        <a href="{{ route('events.orbat.markings.pdf', $event) }}" class="orbat-download-pdf" download>Descargar PDF</a>
                    @endif
                </header>

                @if($visibleOrbatGroups->isEmpty())
                    <div class="events-empty"><strong>ORBAT no disponible</strong><p>No hay grupos visibles para este evento.</p></div>
                @else
                    <div class="event-orbat">
                        @foreach($visibleOrbatGroups as $group)
                            @php
                                $groupName = (string) ($group['name'] ?? 'Grupo sin nombre');
                                $groupSetting = $savedGroupSettings[$groupName] ?? null;
                                $secondInCommandKey = $groupSetting['second_in_command_key'] ?? null;
                                $canEditMarkings = $groupPermissions[$groupName] ?? false;
                                $hasSavedMarkings = $groupSetting !== null
                                    || collect($group['slots'])->contains(fn ($slot) => isset($savedMarkings[$slot['slot_key'] ?? '']));
                                $showMarkingFlip = ($canEditMarkings || $hasSavedMarkings) && $group['slots']->isNotEmpty();
                            @endphp
                            <section class="event-orbat__group" data-orbat-flip-card data-marking-group="{{ $groupName }}"
                                data-markings-endpoint="{{ route('events.orbat.markings.update', $event) }}"
                                data-markings-editable="{{ $canEditMarkings ? '1' : '0' }}">
                                <header>
                                    <div><span>Grupo</span><h3>{{ $group['name'] ?? 'Grupo sin nombre' }}</h3></div>
                                    @if($group['faction'])
                                        <div class="event-orbat__faction">

                                            @if($group['faction']->army?->image)
                                                <img
                                                    src="{{
                                                        asset(
                                                            'storage/'
                                                            . $group['faction']->army->image
                                                        )
                                                    }}"
                                                    alt="{{
                                                        $group['faction']->army->name
                                                    }}"
                                                    class="event-orbat__army-logo"
                                                >
                                            @endif

                                            <div class="event-orbat__faction-copy">
                                                <strong>
                                                    {{ $group['faction']->name }}
                                                </strong>

                                                @if($group['faction']->army)
                                                    <span>
                                                        {{ $group['faction']->army->name }}
                                                    </span>
                                                @endif
                                            </div>

                                        </div>
                                    @endif
                                </header>
                                @if(! empty($groupSetting['updated_at']))
                                    <div class="orbat-marking-front-meta" data-orbat-normal-face>
                                        Última edición de numeraciones y colores: {{ $groupSetting['updated_by'] ?? 'Sistema' }}
                                        · {{ \Carbon\Carbon::parse($groupSetting['updated_at'])->format('d/m H:i') }}
                                    </div>
                                @endif

                                @if($showMarkingFlip)
                                    <button type="button" class="orbat-flip-corner" data-orbat-flip aria-label="Ver numeraciones y colores de {{ $groupName }}" title="Girar tarjeta">↻</button>
                                    <div class="orbat-marking-back" data-orbat-marking-back hidden
                                         data-marking-second="{{ $secondInCommandKey }}"
                                         data-marking-team-titles='@json($groupSetting['color_team_titles'] ?? [])'
                                         data-marking-color-order='@json($groupSetting['color_order'] ?? \App\Services\EventOrbatMarkingService::DEFAULT_COLOR_ORDER)'>
                                        <div class="orbat-marking-back__heading">
                                            <div>
                                                <strong>Numeraciones y colores</strong>
                                            </div>
                                            @if($canEditMarkings)
                                                <button type="button" class="orbat-marking-edit-toggle" data-marking-edit aria-pressed="false" title="Editar numeraciones y colores">✎ Editar</button>
                                            @endif
                                        </div>
                                        <div class="orbat-marking-teams" data-marking-team-preview aria-label="Equipos de fuego"></div>
                                        @if($canEditMarkings)
                                            <div class="orbat-color-order" data-marking-editor-only hidden>
                                                <strong>Orden de grupos de colores</strong>
                                                <div data-marking-order-controls></div>
                                            </div>
                                        @endif
                                        <div class="orbat-marking-rows" data-marking-rows>
                                            @foreach($group['slots'] as $markingSlot)
                                                @php
                                                    $markingKey = (string) ($markingSlot['slot_key'] ?? '');
                                                    $markingAssigned = $markingSlot['assignment'] ?? null;
                                                    $markingUserName = $markingAssigned?->user?->nick ?? $markingAssigned?->ally?->name ?? ($markingAssigned?->ally_nickname ?? null);
                                                    $markingData = $savedMarkings[$markingKey] ?? ['number' => null, 'color' => 'white'];
                                                    $markingColor = $markingData['color'] ?? 'white';
                                                    $markingColorLabel = ['white' => 'Blanco', 'green' => 'Verde', 'yellow' => 'Amarillo', 'red' => 'Rojo', 'blue' => 'Azul'][$markingColor] ?? 'Blanco';
                                                @endphp
                                                @if($markingKey !== '')
                                                    <div class="orbat-marking-row" data-marking-row data-slot-key="{{ $markingKey }}"
                                                         data-marking-number="{{ $markingData['number'] ?? '' }}"
                                                         data-marking-color="{{ $markingColor }}"
                                                         data-marking-occupied="{{ $markingUserName ? '1' : '0' }}">
                                                        <div class="orbat-marking-number-column">
                                                            <span class="orbat-marking-number-label" data-marking-display-number>{{ $markingData['number'] ?? '—' }}</span>
                                                            @if($canEditMarkings && $markingUserName)
                                                                <input type="number" min="1" max="999" class="orbat-marking-number" data-marking-input-number
                                                                    value="{{ $markingData['number'] ?? '' }}" placeholder="Nº" aria-label="Número de {{ $markingUserName }}" hidden>
                                                            @endif
                                                        </div>
                                                        <div class="orbat-marking-color-column">
                                                            <span class="orbat-marking-color-label" data-marking-display-color>{{ $markingColorLabel }}</span>
                                                            @if($canEditMarkings && $markingUserName)
                                                                <select class="orbat-marking-color" data-marking-input-color aria-label="Color de {{ $markingUserName }}" hidden>
                                                                    @foreach(['white' => 'Blanco', 'green' => 'Verde', 'yellow' => 'Amarillo', 'red' => 'Rojo', 'blue' => 'Azul'] as $choice => $label)
                                                                        <option value="{{ $choice }}" @selected($markingColor === $choice)>{{ $label }}</option>
                                                                    @endforeach
                                                                </select>
                                                            @endif
                                                        </div>
                                                        <div class="orbat-marking-player">
                                                            <span>{{ $markingUserName ?: 'Puesto libre' }}</span>
                                                            <span data-marking-second-badge class="orbat-marking-second-badge" @if($secondInCommandKey !== $markingKey) hidden @endif>2.º al mando</span>
                                                        </div>
                                                        <small class="orbat-marking-role">
                                                            @if(($markingSlot['slot_type'] ?? null)?->image)
                                                                <img src="{{ asset('storage/' . $markingSlot['slot_type']->image) }}"
                                                                     alt="{{ $markingSlot['slot_type']->name ?? 'Tipo de slot' }}"
                                                                     class="event-orbat__slot-type-icon"
                                                                     loading="lazy">
                                                            @endif
                                                            <span>{{ $markingSlot['name'] ?? 'Puesto' }}</span>
                                                        </small>
                                                        @if($canEditMarkings && $markingUserName)
                                                            <label class="orbat-marking-2ic-option" data-marking-editor-only hidden>
                                                                <input type="radio" name="second-{{ $event->id }}-{{ $loop->parent->index }}" value="{{ $markingKey }}"
                                                                    data-marking-second-input @checked($secondInCommandKey === $markingKey)>
                                                                2.º al mando
                                                            </label>
                                                        @endif
                                                    </div>
                                                @endif
                                            @endforeach
                                        </div>
                                        @if($canEditMarkings)
                                            <div class="orbat-fireteam-titles" data-marking-editor-only hidden>
                                                <strong>Títulos por equipo de color (opcionales)</strong>
                                                <p>Se muestran los colores que tienen al menos un integrante.</p>
                                                @foreach(['white' => 'Blanco', 'green' => 'Verde', 'yellow' => 'Amarillo', 'red' => 'Rojo', 'blue' => 'Azul'] as $teamColor => $teamLabel)
                                                    <label class="orbat-fireteam-title" data-marking-team-field="{{ $teamColor }}" hidden>
                                                        <span class="orbat-fireteam-dot orbat-fireteam-dot--{{ $teamColor }}"></span>
                                                        <span>Equipo {{ $teamLabel }}</span>
                                                        <input type="text" maxlength="80" data-marking-team-input="{{ $teamColor }}"
                                                               value="{{ ($groupSetting['color_team_titles'] ?? [])[$teamColor] ?? '' }}"
                                                               placeholder="Nombre del equipo (opcional)">
                                                    </label>
                                                @endforeach
                                            </div>
                                            <div class="orbat-marking-actions" data-marking-editor-only hidden>
                                                <label class="orbat-marking-no-second">
                                                    <input type="radio" name="second-{{ $event->id }}-{{ $loop->index }}" value="" data-marking-second-none @checked($secondInCommandKey === null)>
                                                    Sin segundo al mando
                                                </label>
                                                <button type="button" data-marking-save>Guardar cambios</button>
                                                <button type="button" class="orbat-marking-cancel" data-marking-cancel>Cancelar</button>
                                            </div>
                                        @endif
                                        @if($canEditMarkings)
                                            <div class="orbat-marking-share">
                                                <button type="button" data-marking-copy>Copiar BBCode</button>
                                                <button type="button" data-marking-comment aria-label="Comentar esta numeración"><span class="orbat-comment-desktop">Comentar esta numeración</span><span class="orbat-comment-mobile" aria-hidden="true">Comentar</span></button>
                                            </div>
                                        @endif
                                        <p class="orbat-marking-meta" data-marking-meta>
                                            @if(! empty($groupSetting['updated_at']))
                                                Última edición: <strong data-marking-last-editor>{{ $groupSetting['updated_by'] ?? 'Sistema' }}</strong>
                                                · {{ \Carbon\Carbon::parse($groupSetting['updated_at'])->format('d/m/Y H:i') }}
                                            @else
                                                Todavía no hay cambios guardados.
                                            @endif
                                        </p>
                                        <p role="status" data-marking-status class="orbat-marking-status"></p>
                                    </div>
                                @endif

                                @if($group['slots']->isEmpty())
                                    <p class="event-orbat__empty" data-orbat-normal-face>Este grupo no tiene slots visibles.</p>
                                @else
                                    <div class="event-orbat__slots" data-orbat-normal-face>
                                        @foreach($group['slots'] as $slot)
                                            @php
                                                $assignment = $slot['assignment'];

                                                $occupantName =
                                                    $assignment?->user?->nick
                                                    ?? $assignment?->ally?->name;

                                                $slotKey = $slot['slot_key'] ?? null;

                                                $isOrbatManager =
                                                    $canManageOrbat
                                                    && $event->eventStatus?->name === 'ACTIVO'
                                                    && filled($slotKey)
                                                    && (! $assignment?->user_id || \App\Support\OrbatAssignmentAccess::canAssignUser(auth()->user(), $event, $assignment->user))
                                                    && (! $assignment?->ally_id || \App\Support\OrbatAssignmentAccess::canAssignAlly(auth()->user(), $event));
                                            @endphp

                                            <div
                                                @class([
                                                    'event-orbat__slot',
                                                    'is-occupied' => $slot['is_occupied'],
                                                    'is-owned' => $slot['is_owned_by_user'],
                                                ])

                                                data-slot-key="{{ $slotKey }}"
                                                data-orbat-occupancy="{{ hash('sha256', json_encode([$assignment?->user_id, $assignment?->ally_id, $assignment?->ally_nickname])) }}"
                                                data-orbat-occupied="{{ $slot['is_occupied'] ? '1' : '0' }}"
                                                @if($isOrbatManager)
                                                    data-orbat-slot
                                                    data-manage-url="{{ route(
                                                        'events.slots.manage',
                                                        [
                                                            $event,
                                                            $slotKey,
                                                        ]
                                                    ) }}"
                                                    data-occupant-user-id="{{ $assignment?->user_id }}"
                                                    data-occupant-ally-id="{{ $assignment?->ally_id }}"
                                                    data-occupant-name="{{ $occupantName }}"
                                                    data-context-slot-name="{{ $group['name'] ?? 'Grupo' }} · {{ $slot['name'] ?? 'Slot' }}"
                                                @endif
                                            >
                                                <div class="event-orbat__slot-info">
                                                    <strong>
                                                        {{ $slot['name'] ?? 'Slot sin nombre' }}
                                                    </strong>

                                                    <span class="event-orbat__slot-type">
                                                        @if($slot['slot_type']?->image)
                                                            <img
                                                                src="{{ asset('storage/' . $slot['slot_type']->image) }}"
                                                                alt="{{ $slot['slot_type']->name ?? 'Tipo de slot' }}"
                                                                class="event-orbat__slot-type-icon"
                                                            >
                                                        @endif

                                                        <span>
                                                            {{ $slot['slot_type']?->name ?? 'Sin tipo' }}
                                                        </span>
                                                    </span>
                                                </div>

                                                <div class="event-orbat__slot-action">

                                                    {{-- ======================================================
                                                        USUARIO SQA OCUPANDO EL SLOT
                                                    ======================================================= --}}
                                                    @if($assignment?->user)

                                                        @if($isOrbatManager)

                                                            <div
                                                                class="event-orbat__managed-player"
                                                                draggable="true"
                                                                data-orbat-player
                                                                data-user-id="{{ $assignment->user->id }}"
                                                                data-user-name="{{ $assignment->user->nick }}"
                                                                data-source-slot-key="{{ $slotKey }}"
                                                                data-orbat-context-player
                                                                @if(($event->activity?->activityType?->usesReservations() ?? false) && ($event->activity?->activityType?->allowsReservationStatus($assignment->user->status_id, $assignment->user->status?->name) ?? false)) data-context-can-reserve @endif
                                                            >
                                                                <span
                                                                    class="event-orbat__drag-handle"
                                                                    aria-hidden="true"
                                                                    title="Arrastrar jugador"
                                                                >
                                                                    ⠿
                                                                </span>

                                                                <x-user-link
                                                                    :user="$assignment->user"
                                                                    class="event-orbat__occupant-user"
                                                                    style="--member-group-color: {{ $assignment->occupantStatusColor() }};"
                                                                />

                                                                <button type="button" class="event-orbat-context-trigger" data-orbat-context-open draggable="false" aria-label="Opciones de {{ $assignment->user->nick }}" title="Opciones del jugador">⋯</button>
                                                                @if($slot['is_owned_by_user'])
                                                                    <form
                                                                        method="POST"
                                                                        action="{{ route(
                                                                            'events.slots.unregister',
                                                                            [
                                                                                $event,
                                                                                $slotKey,
                                                                            ]
                                                                        ) }}"
                                                                        data-event-unregister-form data-orbat-mutation
                                                                        data-slot-name="{{ $slot['name'] ?? 'Slot sin nombre' }}"
                                                                        class="event-orbat__self-unregister-form"
                                                                    >
                                                                        @csrf
                                                                        @method('DELETE')
                                                                        <input type="hidden" name="reason" value="" data-event-unregister-reason>
                                                                        <input type="hidden" name="reset_tactical_markings" value="0" data-event-unregister-reset>

                                                                        <button
                                                                            type="button"
                                                                            class="event-orbat__remove-player"
                                                                            data-event-unregister-open
                                                                            draggable="false"
                                                                            title="Desapuntarme del ORBAT"
                                                                            aria-label="Desapuntarme del ORBAT"
                                                                        >
                                                                            ×
                                                                        </button>
                                                                    </form>
                                                                @else
                                                                    <button
                                                                        type="button"
                                                                        class="event-orbat__remove-player"
                                                                        data-orbat-remove
                                                                        data-user-name="{{ $assignment->user->nick }}"
                                                                        draggable="false"
                                                                        title="Eliminar del ORBAT"
                                                                        aria-label="Eliminar a {{ $assignment->user->nick }} del ORBAT"
                                                                    >
                                                                        ×
                                                                    </button>
                                                                @endif
                                                            </div>

                                                        @else

                                                            <strong
                                                                class="event-orbat__occupant-user"
                                                                style="--member-group-color: {{ $assignment->occupantStatusColor() }};"
                                                            >
                                                                {{ $assignment->user->orbatDisplayName() }}
                                                            </strong>

                                                        @endif

                                                    {{-- ======================================================
                                                        ALIADO EXTERNO
                                                    ======================================================= --}}
                                                    @elseif($assignment?->ally)

                                                        @if($event->eventStatus?->name === 'ACTIVO' && \App\Support\AllyNicknameAccess::canEdit(auth()->user(), $assignment))
                                                            <details class="event-orbat__ally-nickname-editor" style="min-width:0;max-width:100%;">
                                                                <summary style="display:flex;align-items:center;gap:7px;cursor:pointer;list-style:none;" title="Editar nick de aliado">
                                                                    <span class="event-orbat__occupant">
                                                                        @if(filled($assignment->ally_nickname))[{{ $assignment->ally->name }}] {{ $assignment->ally_nickname }}@else{{ $assignment->ally->name }}@endif
                                                                    </span>
                                                                    <span aria-hidden="true" style="color:#e6a600;display:inline-flex;align-items:center;" title="Editar nick">
                                                                        <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20h9"/><path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L9 17l-4 1 1-4Z"/></svg>
                                                                    </span>
                                                                    <span class="sr-only">Editar nick de aliado {{ $assignment->ally->name }}</span>
                                                                </summary>
                                                                <form action="{{ route('events.slots.ally-nickname', [$event, $slotKey]) }}" method="POST" data-orbat-mutation class="event-orbat__ally-nickname-form" style="display:flex;align-items:center;gap:5px;margin-top:7px;flex-wrap:wrap;">
                                                                    @csrf
                                                                    @method('PATCH')
                                                                    <label class="sr-only" for="ally-nickname-{{ $assignment->id }}">Nombre del jugador de {{ $assignment->ally->name }}</label>
                                                                    <input id="ally-nickname-{{ $assignment->id }}" name="ally_nickname" type="text" maxlength="80" value="{{ $assignment->ally_nickname }}" placeholder="Nombre del jugador (opcional)" style="max-width:190px;min-width:0;background:#171b21;color:#fff;border:1px solid #535865;border-radius:4px;padding:5px;">
                                                                    <button type="submit" style="border:1px solid #e6a600;color:#e6a600;background:transparent;border-radius:4px;padding:5px 8px;cursor:pointer;">Guardar</button>
                                                                    <button type="button" onclick="this.closest('details').open=false" style="border:0;color:#aeb6c5;background:transparent;padding:5px;cursor:pointer;">Cancelar</button>
                                                                </form>
                                                            </details>
                                                        @else
                                                            <span class="event-orbat__occupant">
                                                                @if(filled($assignment->ally_nickname))[{{ $assignment->ally->name }}] {{ $assignment->ally_nickname }}@else{{ $assignment->ally->name }}@endif
                                                            </span>
                                                        @endif

                                                        @if($isOrbatManager)
                                                            <button
                                                                type="button"
                                                                class="event-orbat__remove-player"
                                                                data-orbat-remove
                                                                data-user-name="{{ $assignment->ally->name }}"
                                                                draggable="false"
                                                                title="Eliminar del ORBAT"
                                                                aria-label="Eliminar a {{ $assignment->ally->name }} del ORBAT"
                                                            >
                                                                ×
                                                            </button>
                                                        @endif

                                                    {{-- ======================================================
                                                        SLOT LIBRE
                                                    ======================================================= --}}
                                                    @else

                                                        <span class="event-orbat__occupant">
                                                            Libre
                                                        </span>

                                                        @if($isOrbatManager)
                                                            <button
                                                                type="button"
                                                                class="event-orbat__assign-player"
                                                                data-orbat-assign
                                                                data-slot-key="{{ $slotKey }}"
                                                                data-slot-name="{{ $slot['name'] ?? 'Slot sin nombre' }}"
                                                                data-group-name="{{ $group['name'] ?? 'Grupo sin nombre' }}"
                                                            >
                                                                + Asignar
                                                            </button>
                                                        @endif

                                                    @endif


                                                    {{-- ======================================================
                                                        CONTROLES NORMALES DE INSCRIPCIÓN

                                                        Los dejamos para slots libres.

                                                        En un slot ocupado, si eres gestor ORBAT,
                                                        ya tienes arrastrar + X.
                                                    ======================================================= --}}

                                                    @if(! $isOrbatManager || ! $slot['is_occupied'])

                                                        @if($slot['is_owned_by_user'])

                                                            @if($rouletteLockRoom)
                                                                <span class="event-orbat__unavailable event-orbat__unavailable--roulette">
                                                                    🎯 Ruleta en juego
                                                                </span>
                                                            @elseif($event->eventStatus?->name === 'ACTIVO')
                                                                <form
                                                                    method="POST"
                                                                    action="{{ route(
                                                                        'events.slots.unregister',
                                                                        [
                                                                            $event,
                                                                            $slotKey,
                                                                        ]
                                                                    ) }}"
                                                                    data-event-unregister-form data-orbat-mutation
                                                                    data-slot-name="{{ $slot['name'] ?? 'Slot sin nombre' }}"
                                                                >
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <input type="hidden" name="reason" value="" data-event-unregister-reason>
                                                                        <input type="hidden" name="reset_tactical_markings" value="0" data-event-unregister-reset>

                                                                    <button
                                                                        type="button"
                                                                        class="event-orbat__unregister-button"
                                                                        data-event-unregister-open
                                                                    >
                                                                        Desapuntarme
                                                                    </button>
                                                                </form>
                                                            @else
                                                                <span class="event-orbat__own-slot">
                                                                    Tu slot
                                                                </span>
                                                            @endif

                                                        @elseif($slot['can_register'])

                                                            <form
                                                                method="POST"
                                                                action="{{ route(
                                                                    'events.slots.register',
                                                                    [
                                                                        $event,
                                                                        $slotKey,
                                                                    ]
                                                                ) }}"
                                                                data-orbat-mutation
                                                                @if(! $currentUserSlot && ! $currentUserReservation && $eventReservations->isNotEmpty())
                                                                    data-reservation-warning
                                                                    data-reservation-names="{{ $eventReservations->map(fn ($reservation) => $reservation->user->nick)->values()->toJson() }}"
                                                                    data-reservation-slot-name="{{ $slot['name'] ?? 'Slot sin nombre' }}"
                                                                @endif
                                                            >
                                                                @csrf

                                                                <button
                                                                    type="submit"
                                                                    class="event-orbat__register-button"
                                                                >
                                                                    {{ $slot['will_move_user']
                                                                        ? 'Cambiarme aquí'
                                                                        : 'Apuntarme'
                                                                    }}
                                                                </button>
                                                            </form>

                                                        @elseif(
                                                            ! $slot['is_occupied']
                                                            && $event->eventStatus?->name === 'ACTIVO'
                                                        )

                                                            @if($rouletteLockRoom)
                                                                <span class="event-orbat__unavailable event-orbat__unavailable--roulette">
                                                                    🎯 Ruleta en juego
                                                                </span>
                                                            @else
                                                            @guest
                                                                <a
                                                                    href="{{ route('login') }}"
                                                                    class="event-orbat__login-link"
                                                                >
                                                                    Inicia sesión para apuntarte
                                                                </a>
                                                            @else
                                                                <span class="event-orbat__unavailable">
                                                                    {{ $hasPendingReserveRetutoring
                                                                        ? 'Retutoría pendiente'
                                                                        : (! ($event->activity?->activityType?->allowsParticipationStatus(auth()->user()->status_id) ?? true)
                                                                            ? 'Tu estado no puede apuntarse a este tipo de actividad'
                                                                            : 'Tu estado no permite ocupar este slot')
                                                                    }}
                                                                </span>
                                                            @endguest
                                                            @endif

                                                        @endif

                                                    @endif
                                                </div>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif
                            </section>
                        @endforeach
                    </div>
                @endif
                @if(
                    $canManageOrbat
                    && $event->eventStatus?->name === 'ACTIVO'
                )
                    <dialog
                        class="event-orbat-assign-modal"
                        data-orbat-assign-modal
                    >
                        <div class="event-orbat-assign-modal__panel">

                            <header class="event-orbat-assign-modal__header">
                                <div>
                                    <span>Gestión de ORBAT</span>

                                    <h3>
                                        Asignar slot
                                    </h3>

                                    <p data-orbat-assign-context>
                                        Selecciona un miembro o aliado.
                                    </p>
                                </div>

                                <button
                                    type="button"
                                    class="event-orbat-assign-modal__close"
                                    data-orbat-assign-close
                                    aria-label="Cerrar"
                                >
                                    ×
                                </button>
                            </header>

                            <div class="event-orbat-assign-modal__search">
                                <label for="orbat-assignee-search">
                                    Buscar
                                </label>

                                <input
                                    id="orbat-assignee-search"
                                    type="search"
                                    placeholder="Buscar miembro o aliado..."
                                    autocomplete="off"
                                    data-orbat-assignee-search
                                >
                            </div>

                            <div class="event-orbat-assign-modal__search">
                                <label for="orbat-ally-nickname">Nombre del jugador aliado (opcional)</label>
                                <input id="orbat-ally-nickname" type="text" maxlength="80"
                                       placeholder="Ej.: John_Smith (solo para aliados)"
                                       autocomplete="off" data-orbat-ally-nickname>
                            </div>

                            <div
                                class="event-orbat-assign-modal__lists"
                                data-orbat-assignee-lists
                            >

                                {{-- ======================================================
                                    MIEMBROS
                                ======================================================= --}}

                                <section
                                    class="event-orbat-assign-modal__group"
                                    data-orbat-assignee-group
                                >
                                    <header>
                                        <h4>Miembros</h4>

                                        <span>
                                            {{ $orbatAssignableUsers->count() }}
                                        </span>
                                    </header>

                                    <div class="event-orbat-assign-modal__options">

                                        @forelse($orbatAssignableUsers as $assignableUser)

                                            <button
                                                type="button"
                                                class="event-orbat-assignee"
                                                data-orbat-assignee
                                                data-assignee-type="user"
                                                data-assignee-id="{{ $assignableUser->id }}"
                                                data-assignee-name="{{ $assignableUser->nick }}"
                                            >
                                                <span
                                                    class="event-orbat-assignee__avatar"
                                                    aria-hidden="true"
                                                >
                                                    {{ mb_strtoupper(
                                                        mb_substr(
                                                            $assignableUser->nick,
                                                            0,
                                                            1
                                                        )
                                                    ) }}
                                                </span>

                                                <span class="event-orbat-assignee__copy">
                                                    <strong>
                                                        {{ $assignableUser->nick }}
                                                    </strong>

                                                    <small>
                                                        {{ $assignableUser->getAttribute('is_event_reservation') ? 'Reserva · ' : '' }}{{ $assignableUser->status?->name ?? 'Sin estado' }}
                                                    </small>
                                                </span>
                                            </button>

                                        @empty

                                            <p class="event-orbat-assign-modal__empty">
                                                No hay miembros disponibles.
                                            </p>

                                        @endforelse

                                    </div>
                                </section>


                                {{-- ======================================================
                                    ALIADOS
                                ======================================================= --}}

                                <section
                                    class="event-orbat-assign-modal__group"
                                    data-orbat-assignee-group
                                >
                                    <header>
                                        <h4>Aliados</h4>

                                        <span>
                                            {{ $orbatAssignableAllies->count() }}
                                        </span>
                                    </header>

                                    <div class="event-orbat-assign-modal__options">

                                        @forelse($orbatAssignableAllies as $assignableAlly)

                                            <button
                                                type="button"
                                                class="event-orbat-assignee"
                                                data-orbat-assignee
                                                data-assignee-type="ally"
                                                data-assignee-id="{{ $assignableAlly->id }}"
                                                data-assignee-name="{{ $assignableAlly->name }}"
                                            >

                                                @if($assignableAlly->image)

                                                    <img
                                                        src="{{ asset(
                                                            'storage/'
                                                            . $assignableAlly->image
                                                        ) }}"
                                                        alt=""
                                                        class="event-orbat-assignee__image"
                                                        loading="lazy"
                                                    >

                                                @else

                                                    <span
                                                        class="event-orbat-assignee__avatar"
                                                        aria-hidden="true"
                                                    >
                                                        {{ mb_strtoupper(
                                                            mb_substr(
                                                                $assignableAlly->name,
                                                                0,
                                                                1
                                                            )
                                                        ) }}
                                                    </span>

                                                @endif

                                                <span class="event-orbat-assignee__copy">
                                                    <strong>
                                                        {{ $assignableAlly->name }}
                                                    </strong>

                                                    <small>
                                                        Aliado
                                                    </small>
                                                </span>

                                            </button>

                                        @empty

                                            <p class="event-orbat-assign-modal__empty">
                                                No hay aliados disponibles.
                                            </p>

                                        @endforelse

                                    </div>
                                </section>

                            </div>

                            <p
                                class="event-orbat-assign-modal__no-results"
                                data-orbat-assignee-empty
                                hidden
                            >
                                No se encontraron resultados.
                            </p>

                            <footer class="event-orbat-assign-modal__footer">

                                <button
                                    type="button"
                                    class="btn btn-outline"
                                    data-orbat-assign-close
                                >
                                    Cancelar
                                </button>

                            </footer>

                        </div>
                    </dialog>
                @endif
            </section>

