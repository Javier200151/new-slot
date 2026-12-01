            <details id="movimientos" class="event-slot-history">
                <summary>
                    <span>Movimientos de slots</span>
                    <strong>{{ $slotHistory->count() }}</strong>
                </summary>

                <div class="event-slot-history__content">
                    @if($slotHistory->isEmpty())
                        <p>Todavía no se ha registrado ningún movimiento.</p>
                    @else
                        <ol>
                            @foreach($slotHistory as $movement)

                                @php
                                    $memberName =
                                        $movement->user?->nick
                                        ?? $movement->ally?->name
                                        ?? 'Usuario eliminado';
                                @endphp

                                <li>
                                    <div class="event-slot-history__movement">
                                        <strong>{{ $memberName }}</strong>

                                        @if($movement->action === 'moved')
                                            <span>
                                                se movió de
                                                <b>{{ $movement->from_slot_group }} · {{ $movement->from_slot_name }}</b>
                                                a
                                                <b>{{ $movement->to_slot_group }} · {{ $movement->to_slot_name }}</b>
                                            </span>
                                        @elseif($movement->action === 'unassigned')
                                            <span>
                                                se desapuntó de
                                                <b>{{ $movement->from_slot_group }} · {{ $movement->from_slot_name }}</b>
                                            </span>
                                        @else
                                            <span>
                                                se apuntó a
                                                <b>{{ $movement->to_slot_group }} · {{ $movement->to_slot_name }}</b>
                                            </span>
                                        @endif
                                    </div>

                                    <div class="event-slot-history__meta">
                                        @if($movement->changedBy)
                                            <span>Gestionado por {{ $movement->changedBy->nick }}</span>
                                        @endif
                                        <time datetime="{{ $movement->created_at?->toIso8601String() }}">
                                            {{ $movement->created_at?->format('d/m/Y H:i') }}
                                        </time>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    @endif
                </div>
            </details>

