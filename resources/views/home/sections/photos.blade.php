<section id="home-photos" class="home-news-section home-social-section">
    <div class="container">
        <div class="google-photos-feed">
            <div class="google-photos-feed__heading">
                <div>
                    <span class="section-index">{{ $sectionNumber }}</span>
                    <span class="section-label">Google Fotos</span>
                    <h3>Últimas fotos de Squad ALPHA</h3>
                </div>

                <a
                    class="home-text-link"
                    href="{{ $googlePhotosAlbumUrl }}"
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    Ver álbum completo <span aria-hidden="true">↗</span>
                </a>
            </div>

            @if($googlePhotos->isNotEmpty())
                <div class="google-photos-grid">
                    @foreach($googlePhotos as $photo)
                        <a
                            class="google-photo-card"
                            href="{{ $googlePhotosAlbumUrl }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Abrir álbum FOTOS SQUAD ALPHA RRSS en Google Fotos"
                        >
                            <img
                                src="{{ $photo['image'] }}"
                                alt="Foto reciente de Squad ALPHA"
                                loading="lazy"
                            >
                            <span class="google-photo-card__overlay">
                                <span aria-hidden="true">▣</span>
                                <strong>VER EN GOOGLE FOTOS ↗</strong>
                            </span>
                        </a>
                    @endforeach
                </div>
            @else
                <div class="google-photos-feed__fallback">
                    <span aria-hidden="true">▣</span>
                    <p>Las últimas fotos de Squad ALPHA están disponibles en nuestro álbum público.</p>
                    <a
                        class="home-text-link"
                        href="{{ $googlePhotosAlbumUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                    >
                        Abrir Google Fotos ↗
                    </a>
                </div>
            @endif
        </div>
    </div>
</section>
