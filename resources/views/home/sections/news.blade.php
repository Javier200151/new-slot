{{-- ACTUALIDAD / NEWSLETTER --}}
<section id="actualidad" class="home-news-section">
    <div class="container">
        <header class="home-section-heading">
            <div>
                <span class="section-index">{{ $sectionNumber }}</span>
                <span class="section-label">Actualidad</span>
            </div>

            <div class="home-section-heading__copy">
                <h2>{{ $settings->news_title }}</h2>
                @if($settings->news_intro)
                    <div class="bbcode-rich forum-rich">{!! \App\Support\BbcodeMarkup::render($settings->news_intro) !!}</div>
                @endif
            </div>

        </header>

        @if($news->isNotEmpty())
            <div class="home-news-grid">
                @foreach($news as $item)
                    <article class="home-news-card {{ $loop->first ? 'home-news-card--featured' : '' }}">
                        @if($item->image)
                            <div class="home-news-card__media">
                                <img src="{{ asset('storage/' . $item->image) }}" alt="{{ $item->title }}">
                            </div>
                        @endif

                        <div class="home-news-card__body">
                            <div class="home-news-card__meta">
                                <span>{{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}</span>
                                @if($item->published_at)
                                    <time datetime="{{ $item->published_at->toDateString() }}">
                                        {{ $item->published_at->format('d · m · Y') }}
                                    </time>
                                @endif
                            </div>

                            <h3>{{ $item->title }}</h3>

                            @if($item->excerpt)
                                <div class="bbcode-rich forum-rich">{!! \App\Support\BbcodeMarkup::render($item->excerpt) !!}</div>
                            @endif

                            @if($item->body)
                                <div class="home-news-card__content">
                                    {!! \App\Support\BbcodeMarkup::render($item->body) !!}
                                </div>
                            @endif

                            @if($item->external_url)
                                <a href="{{ $item->external_url }}" target="_blank" rel="noopener noreferrer" class="home-text-link">
                                    Ver publicación <span aria-hidden="true">↗</span>
                                </a>
                            @endif
                        </div>
                    </article>
                @endforeach
            </div>
        @else
            <div class="home-empty-state">
                <span>ALPHA / NEWS</span>
                <p>La próxima novedad de la comunidad aparecerá aquí.</p>
            </div>
        @endif

    </div>
</section>
