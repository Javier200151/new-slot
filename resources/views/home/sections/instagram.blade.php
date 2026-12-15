<section id="home-instagram" class="home-news-section home-social-section">
    <div class="container">
        <div class="instagram-feed">
            <div class="instagram-feed__heading">
                <div>
                    <span class="section-index">{{ $sectionNumber }}</span>
                    <span class="section-label">Instagram</span>
                    <h3>Último en @squadalpha_es</h3>
                </div>

                <a
                    class="social-link social-link--instagram instagram-feed__profile-link"
                    href="{{ $settings->instagram_url ?: 'https://www.instagram.com/squadalpha_es/' }}"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    <span class="social-link__icon" aria-hidden="true">◎</span>
                    Instagram
                    <span aria-hidden="true">↗</span>
                </a>
            </div>

            @if($instagramPosts->isNotEmpty())
                <div class="instagram-grid">
                    @foreach($instagramPosts as $post)
                        <a
                            class="instagram-card"
                            href="{{ $post['permalink'] }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Abrir publicación de Instagram de Squad ALPHA"
                        >
                            <div class="instagram-card__media">
                                @if($post['image'])
                                    <img
                                        src="{{ $post['image'] }}"
                                        alt="{{ $post['caption'] ? \Illuminate\Support\Str::limit($post['caption'], 90) : 'Publicación de @squadalpha_es' }}"
                                        loading="lazy"
                                    >
                                @else
                                    <div class="instagram-card__placeholder">@squadalpha_es</div>
                                @endif

                                <div class="instagram-card__overlay">
                                    <span>◎</span>
                                    <strong>{{ $post['media_type'] === 'VIDEO' ? 'REEL / VÍDEO' : ($post['media_type'] === 'CAROUSEL_ALBUM' ? 'CARRUSEL' : 'PUBLICACIÓN') }}</strong>
                                </div>
                            </div>

                            <div class="instagram-card__body">
                                @if($post['timestamp'])
                                    <time datetime="{{ $post['timestamp']->toIso8601String() }}">
                                        {{ $post['timestamp']->format('d/m/Y') }}
                                    </time>
                                @endif

                                <p>
                                    {{ $post['caption']
                                        ? \Illuminate\Support\Str::limit($post['caption'], 135)
                                        : 'Ver publicación de Squad ALPHA en Instagram.' }}
                                </p>
                            </div>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="instagram-feed__fallback">
                    <span>◎</span>
                    <p>Sigue <strong>@squadalpha_es</strong> para ver las últimas publicaciones de la comunidad.</p>
                    <a
                        class="home-text-link"
                        href="{{ $settings->instagram_url ?: 'https://www.instagram.com/squadalpha_es/' }}"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        Abrir Instagram ↗
                    </a>
                </div>
            @endif
        </div>
    </div>
</section>
