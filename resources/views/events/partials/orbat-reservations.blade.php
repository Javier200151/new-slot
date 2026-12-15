            @php
                $canManageReservations = $canManageOrbat && ! $isReadOnly && ! $rouletteLockRoom
                    && $event->eventStatus?->name === 'ACTIVO'
                    && ($event->activity?->activityType?->usesReservations() ?? false);
            @endphp
            @if($canAcceptReservations || $eventReservations->isNotEmpty() || $canManageReservations)
                <section
                    id="reservas"
                    class="event-detail__section event-detail__reservations"
                    aria-labelledby="event-reservations-title"
                    @if($canManageReservations)
                        data-orbat-slot data-slot-key="__reservation__"
                        data-manage-url="{{ route('events.slots.manage', [$event, '__reservation__']) }}"
                    @endif
                >
                    <header>
                        <span id="event-reservations-title">RESERVAS</span>
                        <strong>{{ $eventReservations->count() }}</strong>
                    </header>

                    <div class="event-reservations">
                        <div class="event-reservations__intro">
                            <div>
                                <h3>Cola de reservas</h3>
                                <p>
                                    Los miembros de esta cola no ocupan un slot del ORBAT. Cuando aparezca un hueco libre,
                                    un gestor puede asignarlos desde el botón <b>Asignar</b> o arrastrarlos a un slot libre.
                                </p>
                            </div>

                            @if($event->eventStatus?->name === 'ACTIVO' && ! $isReadOnly)
                                <div class="event-reservations__action">
                                    @if($rouletteLockRoom)
                                        <span class="event-reservations__paused">Pausado mientras la ruleta está activa</span>
                                    @elseif(auth()->check())
                                        @if($currentUserSlot)
                                            <span class="event-reservations__already">Ya estás apuntado en el ORBAT</span>
                                        @elseif($currentUserReservation)
                                            <form method="POST" action="{{ route('events.reservations.destroy', $event) }}" data-orbat-mutation>
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="event-reservations__button event-reservations__button--outline">Salir de reserva</button>
                                            </form>
                                        @elseif($canAcceptReservations && $currentUserCanReserve)
                                            <form method="POST" action="{{ route('events.reservations.store', $event) }}" data-orbat-mutation>
                                                @csrf
                                                <button type="submit" class="event-reservations__button">Reservar</button>
                                            </form>
                                        @elseif($canAcceptReservations)
                                            <span class="event-reservations__paused">
                                                {{ $hasPendingReserveRetutoring
                                                    ? 'Reincorporación pendiente de aprobación por Tutores'
                                                    : 'Tu estado actual no permite reservar'
                                                }}
                                            </span>
                                        @else
                                            <span class="event-reservations__paused">Reservas cerradas</span>
                                        @endif
                                    @elseif($canAcceptReservations)
                                        <a class="event-reservations__button" href="#login-modal">Inicia sesión para reservar</a>
                                    @endif
                                </div>
                            @endif
                        </div>

                        @if($canManageReservations)
                            <button type="button" class="event-reservations__button" data-reservation-admin-add>Añadir persona a reserva</button>
                            <div hidden data-reservation-candidates>
                                @foreach($orbatAssignableUsers as $candidate)
                                    @if(! $candidate->getAttribute('is_event_reservation') && $event->activity?->activityType?->allowsReservationStatus($candidate->status_id, $candidate->status?->name) && $event->activity?->activityType?->allowsParticipationStatus($candidate->status_id))
                                        <span data-candidate-id="{{ $candidate->id }}" data-candidate-name="{{ $candidate->nick }}" data-candidate-status="{{ $candidate->status?->name }}"></span>
                                    @endif
                                @endforeach
                            </div>
                            <div class="event-reservations__dropzone" data-orbat-slot data-slot-key="__reservation__"
                                 data-manage-url="{{ route('events.slots.manage', [$event, '__reservation__']) }}">
                                Arrastra aquí un jugador del ORBAT para moverlo a Reserva.
                            </div>
                        @endif
                        <details class="event-reservations__dropdown" @if($eventReservations->isNotEmpty()) open @endif>
                            <summary>
                                <span>Ver cola de reservas</span>
                                <strong>{{ $eventReservations->count() }}</strong>
                            </summary>

                            <div class="event-reservations__dropdown-body">
                                @if($eventReservations->isEmpty())
                                    <p class="event-reservations__empty">Todavía no hay nadie en reserva.</p>
                                @else
                                    <ol class="event-reservations__queue">
                                        @foreach($eventReservations as $reservation)
                                            @php($canDragReservation = $canManageReservations && \App\Support\OrbatAssignmentAccess::canAssignUser(auth()->user(), $event, $reservation->user))
                                            <li @if($canDragReservation)
                                                    draggable="true" data-orbat-player data-user-id="{{ $reservation->user_id }}"
                                                    data-user-name="{{ $reservation->user->nick }}" data-source-slot-key="__reservation__"
                                                    data-orbat-context-player
                                                @endif>
                                                <span class="event-reservations__position">{{ $loop->iteration }}</span>
                                                <div class="event-reservations__member">
                                                    <x-user-link
                                                        :user="$reservation->user"
                                                        @style([
                                                            '--member-group-color: '.($reservation->user?->mainSqaGroup?->color ?? '')
                                                            => filled($reservation->user?->mainSqaGroup?->color),
                                                        ])
                                                    />
                                                    <small>En reserva desde {{ $reservation->created_at?->format('d/m H:i') }}</small>
                                                </div>
                                                @if($canDragReservation)
                                                    <div class="event-reservations__manager-note">
                                                        <span title="Arrastrar a un slot libre"><span aria-hidden="true">⠿</span> Arrastrar a slot libre</span>
                                                        <button type="button" class="event-orbat-context-trigger" data-orbat-context-open draggable="false" aria-label="Opciones de {{ $reservation->user->nick }}" title="Opciones del jugador">⋯</button>
                                                    </div>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ol>
                                @endif
                            </div>
                        </details>
                    </div>
                </section>
            @endif

