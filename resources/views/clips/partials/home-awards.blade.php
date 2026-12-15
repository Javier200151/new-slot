<section id="clip-awards-results" class="home-vods-section home-awards" aria-labelledby="home-awards-title">
    <div class="container">
        <header class="home-section-heading home-section-heading--compact">
            <div><span class="section-index">{{ $sectionNumber }}</span><span class="section-label">Comunidad · Premios</span></div>
            <div class="home-section-heading__copy">
                <h2 id="home-awards-title">Clip del año {{ $clipYearContest->year }}</h2>
                <p>Los cinco clips mejor valorados por la comunidad.</p>
            </div>
            <a class="home-text-link" href="{{ route('clips.year', ['year' => $clipYearContest->year]) }}">Ver resultados completos <span aria-hidden="true">→</span></a>
        </header>
        <ol class="home-awards__grid" aria-label="Clasificación del Clip del año">
            @foreach($clipYearWinners as $entry)
                @php($position = $loop->iteration)
                <li class="vod-card home-awards__card home-awards__card--{{ $position }}">
                    <div class="home-awards__place">{{ $position }}.º puesto @if($position === 1)<span> · Ganador</span>@endif</div>
                    <a href="{{ route('clips.show', $entry->clip) }}" class="vod-card__media" aria-label="Reproducir {{ $entry->clip->title }}">
                        @if($entry->clip->thumbnail_url)
                            <img src="{{ $entry->clip->thumbnail_url }}" alt="" loading="lazy">
                        @else
                            <div class="vod-card__placeholder"><span>{{ strtoupper($entry->clip->platform) }}</span><strong>PLAY</strong></div>
                        @endif
                        <span class="vod-card__play" aria-hidden="true">▶</span>
                    </a>
                    <div class="vod-card__body">
                        <h3>{{ $entry->clip->title }}</h3>
                        <p>Presentado por {{ $entry->user?->nick ?? $entry->clip->broadcaster_name ?? 'Squad ALPHA' }}</p>
                        <p class="home-awards__score">☠ {{ number_format((float) $entry->votes_avg_skulls, 2, ',', '.') }}/5 · {{ $entry->votes_count }} {{ $entry->votes_count === 1 ? 'voto' : 'votos' }}</p>
                    </div>
                </li>
            @endforeach
        </ol>
    </div>
</section>
