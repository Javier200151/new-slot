            @if($rouletteLockRoom)
                <div class="event-roulette-lock" data-event-roulette-lock>
                    <div class="event-roulette-lock__backdrop" data-event-roulette-lock-close></div>
                    <section class="event-roulette-lock__dialog" role="dialog" aria-modal="true" aria-labelledby="roulette-lock-title">
                        <span class="event-roulette-lock__eyebrow">🎯 RULETA EN JUEGO</span>
                        <h2 id="roulette-lock-title">El ORBAT está temporalmente congelado</h2>
                        <p>
                            Hay una sala de ruleta activa para este evento. Mientras siga en juego no se puede apuntar,
                            desapuntar ni mover jugadores. Volverá a habilitarse cuando haya ganador, se cierre la sala o caduque.
                        </p>
                        <div class="event-roulette-lock__meta">
                            <span>Sorteo: <b>{{ $rouletteLockRoom->target_slot_group }} · {{ $rouletteLockRoom->target_slot_name }}</b></span>
                            @if($rouletteLockRoom->creator)
                                <span>Creada por <b>{{ $rouletteLockRoom->creator->nick }}</b></span>
                            @endif
                        </div>
                        <div class="event-roulette-lock__actions">
                            @auth
                                @if(\App\Support\CommunityArea::can(auth()->user(), \App\Support\CommunityArea::ROULETTE))
                                    <a class="btn" href="{{ route('community.roulette.show', $rouletteLockRoom) }}">Ver la ruleta</a>
                                @endif
                            @endauth
                            <button type="button" class="btn btn-outline" data-event-roulette-lock-close>Entendido</button>
                        </div>
                    </section>
                </div>
            @endif

