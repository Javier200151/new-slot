@if(count($eventOdinBadges))
    <section class="event-detail__section sqa-odin-results" id="estadisticas-operativo" aria-labelledby="estadisticas-operativo-title">
        <header class="sqa-odin-results__heading">
            <div>
                <span class="sqa-odin-results__eyebrow">ODIN · TELEMETRÍA DEL OPERATIVO</span>
                <h2 id="estadisticas-operativo-title">Estadísticas del operativo</h2>
                <p>Contribuciones registradas en esta partida, independientemente de su estado de cierre.</p>
            </div>
            <span class="sqa-odin-results__count">{{ count($eventOdinBadges) }} {{ count($eventOdinBadges) === 1 ? 'insignia' : 'insignias' }} con actividad</span>
        </header>
        <div class="sqa-odin-results__grid">
            @foreach($eventOdinBadges as $group)
                @php($badge = $group['badge'])
                <details class="sqa-odin-results__badge" @if($loop->first) open @endif>
                    <summary>
                        <span class="sqa-odin-results__image">
                            @if($badge->imageUrl())
                                <img src="{{ $badge->imageUrl() }}" alt="" loading="lazy" width="64" height="64">
                            @else
                                <span aria-hidden="true">{{ $badge->symbol }}</span>
                            @endif
                        </span>
                        <span class="sqa-odin-results__intro">
                            <strong>{{ $badge->name }}</strong>
                            <small>{{ $group['label'] }}</small>
                        </span>
                        <span class="sqa-odin-results__toggle" aria-hidden="true">⌄</span>
                    </summary>
                    <div class="sqa-odin-results__content">
                        <p class="sqa-odin-results__description">{{ $badge->description }}</p>
                        @if(!empty($group['common_duration']))
                            <p class="sqa-odin-results__subtitle"><strong>Tiempo sumado a todos: {{ $group['common_duration'] }}</strong></p>
                            <p class="sqa-odin-results__note">Miembros actualmente apuntados ({{ $group['participants'] }}): {{ implode(' · ', $group['members']) }}. Si cambian las inscripciones, se actualiza el acumulado.</p>
                        @else
                        <p class="sqa-odin-results__subtitle">Top 3 de esta actividad · {{ $badge->direction === 'asc' ? 'Menor valor' : 'Mayor valor' }}</p>
                        <ol class="sqa-odin-results__ranking">
                            @foreach($group['top'] as $entry)
                                <li class="sqa-odin-results__entry">
                                    <span class="sqa-odin-results__rank">{{ $loop->iteration }}</span>
                                    <div class="sqa-odin-results__person">
                                        <strong>{{ $entry['nick'] }}</strong>
                                        <small>{{ $entry['detail'] }}</small>
                                        @include('events.partials.odin-badge-moments', ['moments' => $entry['moments'] ?? []])
                                    </div>
                                    <span class="sqa-odin-results__value">{{ number_format($entry['value'], 2, ',', '.') }}{{ $group['unit'] ? ' '.$group['unit'] : '' }}</span>
                                </li>
                            @endforeach
                        </ol>
                        @if($group['self'])
                            <div class="sqa-odin-results__entry sqa-odin-results__entry--self">
                                <span class="sqa-odin-results__rank sqa-odin-results__rank--self" aria-hidden="true">★</span>
                                <div class="sqa-odin-results__person">
                                    <strong>Tu resultado</strong>
                                    <small>{{ $group['self']['detail'] }}</small>
                                    @include('events.partials.odin-badge-moments', ['moments' => $group['self']['moments'] ?? []])
                                </div>
                                <span class="sqa-odin-results__value">{{ number_format($group['self']['value'], 2, ',', '.') }}{{ $group['unit'] ? ' '.$group['unit'] : '' }}</span>
                            </div>
                        @endif
                        <p class="sqa-odin-results__note">Progreso del operativo, no adjudicación de la insignia histórica. Los valores estimados no acreditan un impacto o causa por sí solos.</p>
                        @endif
                    </div>
                </details>
            @endforeach
        </div>
    </section>
@endif
