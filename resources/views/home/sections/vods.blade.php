{{-- VODS DE STREAMERS --}}
<section id="vods" class="home-vods-section">
    <div class="container">
        <header class="home-section-heading home-section-heading--compact">
            <div>
                <span class="section-index">{{ $sectionNumber }}</span>
                <span class="section-label">Comunidad en directo</span>
            </div>

            <div class="home-section-heading__copy">
                <h2>{{ $settings->streams_title }}</h2>
                @if($settings->streams_intro)
                    <div class="bbcode-rich forum-rich">{!! \App\Support\BbcodeMarkup::render($settings->streams_intro) !!}</div>
                @endif
            </div>

            <a class="home-text-link" href="{{ route('streams.index') }}">
                Ver directos <span aria-hidden="true">→</span>
            </a>
        </header>

        @if($vods->isNotEmpty())
            <div class="vod-grid">
                @foreach($vods as $vod)
                    <article class="vod-card">
                        <a href="{{ $vod['url'] }}" target="_blank" rel="noopener noreferrer" class="vod-card__media">
                            @if($vod['thumbnail'])
                                <img src="{{ $vod['thumbnail'] }}" alt="{{ $vod['title'] }}" loading="lazy">
                            @else
                                <div class="vod-card__placeholder">
                                    <span>{{ strtoupper($vod['platform'] ?: 'VOD') }}</span>
                                    <strong>PLAY</strong>
                                </div>
                            @endif
                            <span class="vod-card__play" aria-hidden="true">▶</span>
                        </a>

                        <div class="vod-card__body">
                            <div class="vod-card__meta">
                                <span>{{ strtoupper($vod['platform'] ?: 'STREAM') }}</span>
                                @if($vod['published_at'])
                                    <time>{{ $vod['published_at']->format('d/m/Y') }}</time>
                                @endif
                            </div>
                            <h3>{{ $vod['title'] }}</h3>
                            <p>{{ $vod['streamer'] }}</p>
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="home-empty-state home-empty-state--vods">
                <span>STREAM / ARCHIVE</span>
                <p>Cuando nuestros streamers guarden una retransmisión, sus últimos VODs aparecerán aquí.</p>
                <a class="home-text-link" href="{{ route('streams.index') }}">Ir a Directos →</a>
            </div>
        @endif
    </div>
</section>
