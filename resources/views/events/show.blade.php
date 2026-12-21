@extends('layouts.metopas')

@php
    $weekdayNames = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];
    $formattedEventDate = $weekdayNames[$event->date->dayOfWeek]
        . ' '
        . $event->date->format('d/m/y H:i')
        . 'H';
    $dayOrNight = match ($activity->day_or_night) {
        'day' => 'Día',
        'night' => 'Noche',
        'both' => 'Día y noche',
        default => null,
    };
    // Una sola condición controla el bloque real y su enlace en el encabezado.
    // Antes de FINALIZADO no se debe mostrar Multimedia.
    $showEventMultimedia = $event->eventStatus?->name === 'FINALIZADO'
        && (
            $eventClips->isNotEmpty()
            || $eventVods->isNotEmpty()
            || $eventPhotos->isNotEmpty()
            || $canAddEventMedia
        );
@endphp

@section('title', $event->name ?: $activity->name)

@section('meta-description', 'Información y ORBAT del evento ' . ($event->name ?: $activity->name) . '.')

@section('body-class', 'event-detail-body')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/events.css') }}?v={{ filemtime(public_path('css/events.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/event-jump-nav.css') }}?v={{ filemtime(public_path('css/event-jump-nav.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/event-orbat-markings.css') }}?v={{ filemtime(public_path('css/event-orbat-markings.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/event-odin-badges.css') }}?v={{ filemtime(public_path('css/event-odin-badges.css')) }}">
@endpush

@push('scripts')
    <script src="{{ asset('js/events.js') }}?v={{ filemtime(public_path('js/events.js')) }}" defer></script>
    <script src="{{ asset('js/event-orbat-markings.js') }}?v={{ filemtime(public_path('js/event-orbat-markings.js')) }}" defer></script>
    @if($event->eventStatus?->name === 'ACTIVO' && app(\App\Services\OrbatRealtime::class)->enabled())
        <script src="{{ asset('js/event-orbat-realtime.js') }}?v={{ filemtime(public_path('js/event-orbat-realtime.js')) }}" defer></script>
    @endif
    <script src="{{ asset('js/event-jump-nav.js') }}?v={{ filemtime(public_path('js/event-jump-nav.js')) }}" defer></script>
@endpush

@section('content')
    <article
        class="event-detail"
        @if(! $isReadOnly && $event->eventStatus?->name === 'ACTIVO')
            data-event-roulette-watch
            data-roulette-room-id="{{ $rouletteLockRoom?->id }}"
            data-roulette-lock-state-url="{{ route('events.roulette-lock-state', $event) }}"
        @endif
        @style([
            '--event-color: ' . ($activity->activityType?->color ?? '') => filled($activity->activityType?->color),
        ])
    >
        <div class="container event-detail__container">
            <nav class="event-detail__breadcrumb" aria-label="Migas de pan">
                <a href="{{ route('events.index', ['month' => $event->date->month, 'year' => $event->date->year]) }}">Eventos</a>
                <span aria-hidden="true">/</span>
                <span>{{ $event->name ?: $activity->name }}</span>
            </nav>
            @if($isReadOnly)
                <div class="event-detail__readonly" role="status">
                    <strong>Vista previa en solo lectura</strong>
                    <span>Este evento está en borrador. Puede consultarse, pero no admite inscripciones, comentarios, multimedia ni cambios desde la web pública.</span>
                </div>
            @endif
            @if($canUseEditorMode)
                <div class="event-editor-mode">
                    <button
                        type="button"
                        class="event-editor-mode__toggle"
                        data-event-editor-toggle
                        aria-pressed="false"
                    >
                        <span>✎</span>
                        Modo edición
                    </button>

                    <div
                        class="event-editor-mode__tools
                            event-editor-only"
                    >
                        @if($canEditActivity)
                            <a
                                href="{{
                                    \App\Filament\Resources\Activities\ActivityResource::getUrl(
                                        'edit',
                                        ['record' => $activity]
                                    )
                                }}"
                                class="btn btn-outline"
                            >
                                Editar actividad
                            </a>
                        @endif

                        @if($canEditEvent)
                            <a
                                href="{{
                                    \App\Filament\Resources\Events\EventResource::getUrl(
                                        'edit',
                                        ['record' => $event]
                                    )
                                }}"
                                class="btn btn-outline"
                            >
                                Editar evento
                            </a>
                        @endif

                    </div>
                </div>
            @endif

            @if(session('media_status'))
                <div class="event-media__notice event-media__notice--success" role="status">
                    {{ session('media_status') }}
                </div>
            @endif

            @if(session('media_error'))
                <div class="event-media__notice event-media__notice--error" role="alert">
                    {{ session('media_error') }}
                </div>
            @endif

            @error('slot')
                <div class="event-detail__notice is-error" role="alert">{{ $message }}</div>
            @enderror

            @error('reservation')
                <div class="event-detail__notice is-error" role="alert">{{ $message }}</div>
            @enderror

            @if($hasPendingReserveRetutoring)
                <div class="event-roulette-lock event-retutoring-lock" data-event-retutoring-lock>
                    <div class="event-roulette-lock__backdrop" data-event-retutoring-lock-close></div>
                    <section class="event-roulette-lock__dialog" role="dialog" aria-modal="true" aria-labelledby="retutoring-lock-title">
                        <span class="event-roulette-lock__eyebrow">REINCORPORACIÓN PENDIENTE</span>
                        <h2 id="retutoring-lock-title">Todavía no puedes apuntarte a eventos</h2>
                        <p>
                            Has vuelto desde RESERVA y tu reincorporación todavía debe ser aprobada por el Área de Tutores.
                            Hasta entonces no puedes apuntarte a slots ni entrar en reservas de ningún evento.
                        </p>
                        <div class="event-roulette-lock__meta">
                            <span>La revisión puede resolverse con una <b>retutoría aprobada</b> o confirmando que <b>no es necesaria</b>.</span>
                            <span>Tu estado seguirá siendo <b>ACTIVO</b> mientras se completa este proceso.</span>
                        </div>
                        <div class="event-roulette-lock__actions">
                            <button type="button" class="btn btn-outline" data-event-retutoring-lock-close>Entendido</button>
                        </div>
                    </section>
                </div>
            @endif

            <div data-event-roulette-container>
                @include('events.partials.orbat-roulette-lock')
            </div>

            <header class="event-detail__hero">
                <div class="event-detail__hero-copy">
                    <div class="event-detail__eyebrow">

                        <span>
                            {{ $activity->activityType?->name ?? 'Evento' }}
                        </span>

                        <span
                            @class([
                                'is-active' =>
                                    $event->eventStatus?->name === 'ACTIVO',
                            ])
                        >
                            {{ $event->eventStatus?->name }}
                        </span>


                        {{-- ======================================================
                            EVENTO EN DIRECTO
                        ======================================================= --}}

                        @unless($isReadOnly)
                            <a
                                href="{{ route('streams.index') }}"
                                class="event-detail__live"
                                title="Ver retransmisiones en directo"

                                data-event-live
                                data-event-id="{{ $event->id }}"
                                data-stream-status-url="{{ route('streams.status') }}"

                                @if($activeEventStreams->isEmpty())
                                    hidden
                                @endif
                            >
                                <span
                                    class="event-detail__live-dot"
                                    aria-hidden="true"
                                ></span>

                                <span>
                                    EN DIRECTO
                                </span>
                            </a>
                        @endunless

                    </div>

                    <h1>{{ $event->name ?: $activity->name }}</h1>
                    <time datetime="{{ $event->date->toIso8601String() }}">{{ $formattedEventDate }}</time>

                    <nav class="event-detail__section-nav" aria-label="Secciones del evento">
                        @if(count($eventOdinBadges))
                            <a href="#estadisticas-operativo">Estadísticas</a>
                        @endif
                        @if($showEventMultimedia)
                            <a href="#multimedia">
                                Multimedia
                            </a>
                        @endif

                        {{-- <a href="#datos-evento">Datos</a> --}}
                        @if(filled($eventBriefingExtra) || $descriptionSections->isNotEmpty())
                            <a href="#briefing">Briefing</a>
                        @endif
                        @if(($activity->activityType?->usesReservations() ?? true) && ($canAcceptReservations || $eventReservations->isNotEmpty()))
                            <a href="#reservas">Reservas</a>
                        @endif
                        <a href="#orbat">ORBAT</a>
                        {{-- <a href="#movimientos">Movimientos</a> --}}
                        @if(
                            ($activity->activityType?->usesEnemyFactions() ?? true)
                            && $activity->enemyFactions->isNotEmpty()
                        )
                            <a href="#facciones-enemigas">Facciones</a>
                        @endif
                        @if($radioNetworks->isNotEmpty())
                            <a href="#comunicaciones">Comunicaciones</a>
                        @endif
                        @if($addons->isNotEmpty() || filled($addonPackageUrl))
                            <a href="#addons">Addons</a>
                        @endif

                        <a href="#comentarios">Comentarios</a>
                    </nav>

                    {{-- @if($event->name && $event->name !== $activity->name)
                        <p class="event-detail__activity-name">{{ $activity->name }}</p>
                    @endif --}}


                </div>

                @if(($activity->activityType?->usesImage() ?? true) && $activity->image)
                    <figure class="event-detail__cover">
                        <img src="{{ asset('storage/' . $activity->image) }}" alt="{{ $activity->name }}">
                    </figure>
                @endif
            </header>

            <section id="datos-evento" class="event-detail__facts" aria-label="Datos del evento y de la actividad">
                @if($activity->platform)
                    <div>
                        <dt>Plataforma</dt>
                        <dd class="event-detail__fact-with-icon">
                            @if($activity->platform->image)
                                <img
                                    src="{{ asset('storage/' . $activity->platform->image) }}"
                                    alt=""
                                    width="28"
                                    height="28"
                                    style="width:28px;height:28px;max-width:28px;max-height:28px;object-fit:contain;"
                                >
                            @endif
                            <span>{{ $activity->platform->name }}</span>
                        </dd>
                    </div>
                @endif

                @foreach([
                    // ['Tipo', $activity->activityType?->name],
                    // ['Estado del evento', $event->eventStatus?->name],
                    ['Periodo', ($activity->activityType?->usesPeriod() ?? true) ? $activity->period?->name : null],
                    ['Mapa', ($activity->activityType?->usesMap() ?? true) ? $activity->map?->name : null],
                    ['Ambientación', ($activity->activityType?->usesDayOrNight() ?? true) ? $dayOrNight : null],
                    ['Duración', ($activity->activityType?->usesEventEndDate() ?? true) && $event->duration ? $event->duration . ' min' : null],
                    ['Resultado', ($activity->activityType?->usesEventResult() ?? true) ? $event->eventResult?->name : null],
                    ['Editor', ($activity->activityType?->usesEditor() ?? true) ? $activity->editor_display_name : null],
                ] as [$label, $value])
                    @if(filled($value))
                        <div>
                            <dt>{{ $label }}</dt>
                            <dd>
                                @if($label === 'Mapa' && $activity->map)
                                    <a href="{{ route('maps.show', $activity->map) }}">{{ $value }}</a>
                                @else
                                    {{ $value }}
                                @endif
                            </dd>
                        </div>
                    @endif

                @endforeach


                @if(($activity->activityType?->usesCampaign() ?? true) && $activity->campaign)
                    <div>
                        <dt>Campaña</dt>
                        <dd><a href="{{ route('campaigns.show', $activity->campaign) }}">{{ $activity->campaign->name }}</a></dd>
                    </div>
                @endif
            </section>

            @if(
                (($activity->activityType?->usesMulticlans() ?? true) && $event->multiclans)
                || ($activity->activityType?->supportsOcap() ?? false)
                || ($activity->activityType?->supportsRespawn() ?? false)
                || ($activity->activityType?->supportsJip() ?? false)
                || app(\App\Services\Odin\OdinRecordingLinks::class)->showsTag($activity)
                || $publishedAar
            )
                <section class="event-detail__options" aria-label="Opciones de la actividad">

                    @if(($activity->activityType?->usesMulticlans() ?? true) && $event->multiclans)
                        <span class="is-enabled event-detail__option--multiclans">
                            Multiclán
                        </span>
                    @endif

                    @if($activity->activityType?->supportsOcap())
                        @if(
                            $event->eventStatus?->name === 'FINALIZADO'
                            && filled($event->ocap_url)
                        )
                            <a
                                href="{{ $event->ocap_url }}"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="event-detail__ocap-link"
                                title="Abrir OCAP"
                            >
                                OCAP ↗
                            </a>
                        @elseif($activity->ocap)
                            <span class="is-enabled">OCAP</span>
                        @else
                            <span>OCAP</span>
                        @endif
                    @endif

                    @include('odin.tag', ['activity' => $activity, 'odinEvent' => $event])

                    @if($activity->activityType?->supportsRespawn())
                        <span @class(['is-enabled' => $activity->respawn])>Respawn</span>
                    @endif

                    @if($activity->activityType?->supportsJip())
                        <span @class(['is-enabled' => $activity->jip])>JIP</span>
                    @endif

                    @if($publishedAar)
                        <a
                            href="{{ route('campaigns.aars.show', [$activity->campaign, $event]) }}"
                            class="event-detail__aar-link"
                            title="Leer el AAR publicado de este operativo"
                            aria-label="Ver AAR disponible de {{ $event->name ?: $activity->name }}"
                        >
                            AAR disponible ↗
                        </a>
                    @endif
                </section>
            @endif

            @if(
                ($activity->activityType?->awardsMetopa() ?? false)
                && $activity->metopa
            )
                <section class="event-detail__course-metopa" aria-label="Metopa del curso">
                    <span>Metopa del curso</span>
                    <a href="{{ route('metopas.show', $activity->metopa) }}">
                        @if($activity->metopa->image)
                            <img
                                src="{{ asset('storage/' . $activity->metopa->image) }}"
                                alt=""
                            >
                        @endif
                        <strong>{{ $activity->metopa->name }}</strong>
                    </a>

                    @if($canAwardCourseMetopa && $courseMetopaAwardUrl)
                        <a
                            href="{{ $courseMetopaAwardUrl }}"
                            class="btn btn-outline event-course-metopa-action"
                        >
                            🏅 Entregar a los alumnos
                        </a>
                    @endif
                </section>
            @endif




            @include('events.partials.odin-badges')


            {{-- =========================================================
                MULTIMEDIA
            ========================================================= --}}

            @if($showEventMultimedia)

                <section
                    id="multimedia"
                    class="
                        event-detail__section
                        event-media
                    "
                    aria-labelledby="event-media-title"
                >

                    {{-- =================================================
                        CABECERA
                    ================================================== --}}

                    <header class="event-media__header">

                        <div>
                            <span id="event-media-title">
                                Multimedia
                            </span>

                            <small>
                                Clips, fotos y retransmisiones de la partida
                            </small>
                        </div>


                        @if($canAddEventMedia)

                            <button
                                type="button"
                                class="event-media__add-button"
                                data-event-media-form-toggle
                                aria-expanded="{{
                                    $errors->has('type')
                                    || $errors->has('title')
                                    || $errors->has('url')
                                    || $errors->has('photo')
                                    || $errors->has('media')
                                        ? 'true'
                                        : 'false'
                                }}"
                            >
                                <span aria-hidden="true">
                                    +
                                </span>

                                Añadir contenido
                            </button>

                        @endif

                    </header>


                    {{-- =================================================
                        MENSAJES
                    ================================================== --}}

                    @if(session('media_status'))

                        <div
                            class="
                                event-detail__notice
                                is-success
                                event-media__notice
                            "
                            role="status"
                        >
                            {{ session('media_status') }}
                        </div>

                    @endif


                    @error('media')

                        <div
                            class="
                                event-detail__notice
                                is-error
                                event-media__notice
                            "
                            role="alert"
                        >
                            {{ $message }}
                        </div>

                    @enderror


                    {{-- =================================================
                        FORMULARIO
                    ================================================== --}}

                    @if($canAddEventMedia)

                        @php
                            $mediaFormHasErrors =
                                $errors->has('type')
                                || $errors->has('title')
                                || $errors->has('url')
                                || $errors->has('photo')
                                || $errors->has('media');
                        @endphp

                        <div
                            class="event-media-form"
                            data-event-media-form
                            {!! $mediaFormHasErrors ? '' : 'hidden' !!}
                        >

                            <form
                                method="POST"
                                action="{{
                                    route(
                                        'events.media.store',
                                        $event
                                    )
                                }}"
                                class="event-media-form__form"
                                enctype="multipart/form-data"
                            >
                                @csrf


                                {{-- Tipo --}}

                                <div class="event-media-form__field">

                                    <label for="event-media-type">
                                        Tipo
                                    </label>

                                    <select
                                        id="event-media-type"
                                        name="type"
                                        required
                                    >
                                        <option
                                            value="clip"
                                            {{ old('type', 'clip') === 'clip' ? 'selected' : '' }}
                                        >
                                            Clip
                                        </option>

                                        <option
                                            value="vod"
                                            {{ old('type') === 'vod' ? 'selected' : '' }}
                                        >
                                            VOD / Partida completa
                                        </option>

                                        <option
                                            value="photo"
                                            {{ old('type') === 'photo' ? 'selected' : '' }}
                                        >
                                            Foto
                                        </option>
                                    </select>

                                    @error('type')
                                        <small class="is-error">
                                            {{ $message }}
                                        </small>
                                    @enderror

                                </div>


                                {{-- Título --}}

                                <div
                                    class="
                                        event-media-form__field
                                        event-media-form__field--grow
                                    "
                                >

                                    <label for="event-media-title-input">
                                        Título
                                    </label>

                                    <input
                                        id="event-media-title-input"
                                        type="text"
                                        name="title"
                                        value="{{ old('title') }}"
                                        maxlength="160"
                                        placeholder="Ej. Asalto final al complejo"
                                    >

                                    @error('title')
                                        <small class="is-error">
                                            {{ $message }}
                                        </small>
                                    @enderror

                                </div>


                                {{-- URL --}}

                                <div
                                    class="
                                        event-media-form__field
                                        event-media-form__field--url
                                    "
                                    data-event-media-url-field
                                >

                                    <label for="event-media-url">
                                        Enlace de YouTube o Twitch
                                    </label>

                                    <input
                                        id="event-media-url"
                                        type="url"
                                        name="url"
                                        value="{{ old('url') }}"
                                        placeholder="https://..."
                                    >

                                    @error('url')
                                        <small class="is-error">
                                            {{ $message }}
                                        </small>
                                    @enderror

                                </div>

                                <div
                                    class="event-media-form__field event-media-form__field--url"
                                    data-event-media-photo-field
                                    hidden
                                >
                                    <label for="event-media-photo">
                                        Foto
                                    </label>

                                    <input
                                        id="event-media-photo"
                                        type="file"
                                        name="photo"
                                        accept="image/jpeg,image/png,image/webp,image/gif"
                                    >

                                    <small>JPG, PNG, WEBP o GIF. Máximo 10 MB.</small>

                                    @error('photo')
                                        <small class="is-error">
                                            {{ $message }}
                                        </small>
                                    @enderror
                                </div>


                                {{-- Acciones --}}

                                <div class="event-media-form__actions">

                                    <button
                                        type="button"
                                        class="btn btn-outline"
                                        data-event-media-form-cancel
                                    >
                                        Cancelar
                                    </button>

                                    <button
                                        type="submit"
                                        class="btn"
                                    >
                                        Publicar
                                    </button>

                                </div>

                            </form>

                        </div>

                    @endif


                    {{-- =================================================
                        CLIPS
                    ================================================== --}}

                    @if($eventClips->isNotEmpty())

                        <div class="event-media__clips">

                            <div class="event-media__subheading">

                                <div>
                                    <span>Clips</span>

                                    <small>
                                        Momentos destacados de la partida
                                    </small>
                                </div>
                             
                                    <div
                                        class="event-media-carousel__controls"
                                        aria-label="Controles del carrusel"
                                    >
                                        <button
                                            type="button"
                                            data-event-media-prev
                                            aria-label="Clip anterior"
                                        >
                                            ‹
                                        </button>

                                        <span data-event-media-counter>
                                            1 / {{ $eventClips->count() }}
                                        </span>

                                        <button
                                            type="button"
                                            data-event-media-next
                                            aria-label="Clip siguiente"
                                        >
                                            ›
                                        </button>
                                    </div>
                                

                            </div>


                            {{-- Carrusel --}}

                            <div
                                class="event-media-carousel"
                                data-event-media-carousel
                                data-total="{{ $eventClips->count() }}"
                            >

                                <div
                                    class="event-media-carousel__track"
                                    data-event-media-track
                                >

                                    @foreach($eventClips as $clip)

                                        @php
                                            $clipEmbedUrl =
                                                $clip->getEmbedUrl();

                                            $canDeleteClip =
                                                $clip->exists && auth()->check()
                                                && (
                                                    (int) auth()->id()
                                                        === (int) $clip->user_id

                                                    || $canModerateEventMedia
                                                );
                                        @endphp

                                        <article
                                            class="
                                                event-media-card
                                                {{ $loop->first ? 'is-active' : '' }}
                                            "
                                            data-event-media-slide
                                            data-media-index="{{ $loop->index }}"
                                        >

                                            {{-- =========================================
                                                REPRODUCTOR
                                            ========================================== --}}

                                            <div class="event-media-card__player">

                                                @if($clipEmbedUrl)

                                                    <iframe
                                                        src="{{ $clipEmbedUrl }}"
                                                        title="{{ $clip->getDisplayTitle() }}"
                                                        loading="{{
                                                            $loop->first
                                                                ? 'eager'
                                                                : 'lazy'
                                                        }}"
                                                        allow="
                                                            accelerometer;
                                                            autoplay;
                                                            clipboard-write;
                                                            encrypted-media;
                                                            gyroscope;
                                                            picture-in-picture;
                                                            web-share
                                                        "
                                                        allowfullscreen
                                                    ></iframe>

                                                @else

                                                    <a
                                                        href="{{ $clip->url }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        class="
                                                            event-media-card__external
                                                        "
                                                    >
                                                        <strong>
                                                            Abrir clip
                                                        </strong>

                                                        <span>
                                                            {{ $clip->getProviderName() }}
                                                            ↗
                                                        </span>
                                                    </a>

                                                @endif

                                            </div>


                                            {{-- =========================================
                                                INFORMACIÓN
                                            ========================================== --}}

                                            <div class="event-media-card__info">

                                                <div class="event-media-card__copy">

                                                    <div class="event-media-card__provider">

                                                        <span
                                                            class="{{
                                                                $clip->isYoutube()
                                                                    ? 'is-youtube'
                                                                    : (
                                                                        $clip->isTwitch()
                                                                            ? 'is-twitch'
                                                                            : ''
                                                                    )
                                                            }}"
                                                        >
                                                            {{
                                                                $clip
                                                                    ->getProviderName()
                                                            }}
                                                        </span>

                                                    </div>

                                                    <h3>
                                                        {{
                                                            $clip
                                                                ->getDisplayTitle()
                                                        }}
                                                    </h3>

                                                    <p>
                                                        Añadido por

                                                        <strong>
                                                            {{
                                                                $clip
                                                                    ->getAddedByName()
                                                            }}
                                                        </strong>
                                                    </p>

                                                </div>


                                                <div class="event-media-card__actions">

                                                    @if($clip->getAttribute('community_clip_id'))
                                                        <a href="{{ route('clips.show', $clip->getAttribute('community_clip_id')) }}" class="event-media-card__community-link">Ver clip y comentarios</a>
                                                    @endif
                                                    <a
                                                        href="{{ $clip->url }}"
                                                        target="_blank"
                                                        rel="noopener noreferrer"
                                                        title="Abrir en {{ $clip->getProviderName() }}"
                                                    >
                                                        ↗
                                                    </a>


                                                    @if($canDeleteClip)

                                                        <form
                                                            method="POST"
                                                            action="{{
                                                                route(
                                                                    'events.media.destroy',
                                                                    [
                                                                        $event,
                                                                        $clip,
                                                                    ]
                                                                )
                                                            }}"
                                                            data-sqa-confirm="¿Eliminar este clip?"
                                                        >
                                                            @csrf
                                                            @method('DELETE')

                                                            <button
                                                                type="submit"
                                                                title="Eliminar clip"
                                                                aria-label="Eliminar clip"
                                                            >
                                                                ×
                                                            </button>

                                                        </form>

                                                    @endif

                                                </div>

                                            </div>

                                        </article>

                                    @endforeach

                                </div>

                            </div>

                        </div>

                    @endif


                    {{-- =================================================
                        FOTOS
                    ================================================== --}}

                    @if($eventPhotos->isNotEmpty())
                        <div class="event-media__photos">
                            <div class="event-media__subheading">
                                <div>
                                    <span>Fotos</span>
                                    <small>Imágenes compartidas por miembros ACTIVO</small>
                                </div>
                                <strong>{{ $eventPhotos->count() }}</strong>
                            </div>

                            <div class="event-media-photos">
                                @foreach($eventPhotos as $photo)
                                    @php
                                        $canDeletePhoto = auth()->check()
                                            && ((int) auth()->id() === (int) $photo->user_id || $canModerateEventMedia);
                                    @endphp

                                    <article class="event-media-photo">
                                        <button
                                            type="button"
                                            class="event-media-photo__image"
                                            data-event-image-zoom
                                            data-image-src="{{ $photo->url }}"
                                            data-image-alt="{{ $photo->getDisplayTitle() }}"
                                        >
                                            <img
                                                src="{{ $photo->url }}"
                                                alt="{{ $photo->getDisplayTitle() }}"
                                                loading="lazy"
                                            >
                                        </button>

                                        <div class="event-media-photo__meta">
                                            <div>
                                                <strong>{{ $photo->getDisplayTitle() }}</strong>
                                                <small>Añadida por {{ $photo->getAddedByName() }}</small>
                                            </div>

                                            @if($canDeletePhoto)
                                                <form
                                                    method="POST"
                                                    action="{{ route('events.media.destroy', [$event, $photo]) }}"
                                                    data-sqa-confirm="¿Eliminar esta foto?"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" title="Eliminar foto" aria-label="Eliminar foto">×</button>
                                                </form>
                                            @endif
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </div>
                    @endif


                    {{-- =================================================
                        VODS
                    ================================================== --}}

                    @if($eventVods->isNotEmpty())

                        <div class="event-media__vods">

                            <div class="event-media__subheading">

                                <div>
                                    <span>
                                        Partidas completas
                                    </span>

                                    <small>
                                        Retransmisiones y VODs completos
                                    </small>
                                </div>

                                <strong>
                                    {{ $eventVods->count() }}
                                </strong>

                            </div>


                            <div class="event-media-vods">

                                @foreach($eventVods as $vod)

                                    @php
                                        $canDeleteVod =
                                            $vod->exists && auth()->check()
                                            && (
                                                (int) auth()->id()
                                                    === (int) $vod->user_id

                                                || $canModerateEventMedia
                                            );
                                    @endphp

                                    <article class="event-media-vod">

                                        <a
                                            href="{{ $vod->url }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="event-media-vod__main"
                                        >

                                            <span
                                                class="
                                                    event-media-vod__provider

                                                    {{
                                                        $vod->isYoutube()
                                                            ? 'is-youtube'
                                                            : (
                                                                $vod->isTwitch()
                                                                    ? 'is-twitch'
                                                                    : ''
                                                            )
                                                    }}
                                                "
                                            >
                                                @if($vod->isYoutube())
                                                    ▶
                                                @else
                                                    ◈
                                                @endif
                                            </span>


                                            <span class="event-media-vod__copy">

                                                <strong>
                                                    {{
                                                        $vod
                                                            ->getDisplayTitle()
                                                    }}
                                                </strong>

                                                <small>
                                                    {{
                                                        $vod
                                                            ->getProviderName()
                                                    }}

                                                    · Añadido por

                                                    {{
                                                        $vod
                                                            ->getAddedByName()
                                                    }}
                                                </small>

                                            </span>


                                            <span
                                                class="
                                                    event-media-vod__external
                                                "
                                                aria-hidden="true"
                                            >
                                                ↗
                                            </span>

                                        </a>


                                        @if($canDeleteVod)

                                            <form
                                                method="POST"
                                                action="{{
                                                    route(
                                                        'events.media.destroy',
                                                        [
                                                            $event,
                                                            $vod,
                                                        ]
                                                    )
                                                }}"
                                                class="
                                                    event-media-vod__delete
                                                "
                                                data-sqa-confirm="¿Eliminar este VOD?"
                                            >
                                                @csrf
                                                @method('DELETE')

                                                <button
                                                    type="submit"
                                                    title="Eliminar VOD"
                                                    aria-label="Eliminar VOD"
                                                >
                                                    ×
                                                </button>

                                            </form>

                                        @endif

                                    </article>

                                @endforeach

                            </div>

                        </div>

                    @endif


                    {{-- =================================================
                        ESTADO VACÍO
                    ================================================== --}}

                    @if(
                        $eventClips->isEmpty()
                        && $eventVods->isEmpty()
                        && $eventPhotos->isEmpty()
                    )

                        <div class="event-media__empty">

                            <strong>
                                Todavía no hay contenido multimedia
                            </strong>

                            <p>
                                @if($canAddEventMedia)
                                    Puedes añadir el primer clip, foto o VOD
                                    de esta partida.
                                @else
                                    Aún no se han compartido clips o
                                    retransmisiones de esta partida.
                                @endif
                            </p>

                        </div>

                    @endif

                </section>
            @endif


            @if(filled($eventBriefingExtra) || $descriptionSections->isNotEmpty())
                <section
                    id="briefing"
                    class="event-detail__section"
                >
                    <header>
                        <span>Briefing</span>
                    </header>

                    <div class="event-detail__descriptions">

                        @foreach($descriptionSections as $section)
                            @include('partials.briefing-section', ['section' => $section])
                        @endforeach

                        @if(filled($eventBriefingExtra))
                            <section class="event-briefing-extra">
                                <div class="briefing-section__heading" role="heading" aria-level="3">
                                    Información del evento
                                </div>
                                <div class="briefing-section__content event-rich-content briefing-rich">
                                    {{ $eventBriefingExtra }}
                                </div>
                            </section>
                        @endif

                    </div>
                </section>
            @endif

            @include('events.partials.orbat-reservations')
            @include('events.partials.orbat')
            @include('events.partials.orbat-history')

            @include('partials.enemy-factions-collapsible', ['activity' => $activity])

            @if($radioNetworks->isNotEmpty())
                <details
                    id="comunicaciones"
                    class="
                        event-detail__section
                        event-detail__collapsible
                    "
                >
                    <summary
                        class="event-detail__collapsible-summary"
                    >
                        <div>
                            <span>Comunicaciones</span>

                            <small>
                                Radios y frecuencias de la actividad
                            </small>
                        </div>

                        <strong>
                            {{ $radioNetworks->count() }}
                            {{ $radioNetworks->count() === 1
                                ? 'malla'
                                : 'mallas' }}
                        </strong>
                    </summary>

                    <div class="event-detail__collapsible-content">
                        <div class="event-detail__table-wrap">
                            <table class="event-detail__table">
                                <thead>
                                    <tr>
                                        <th>Malla</th>
                                        <th>Radio</th>
                                        <th>Configuración</th>
                                        <th>Notas</th>
                                    </tr>
                                </thead>

                                <tbody>
                                    @foreach($radioNetworks as $network)
                                        <tr>
                                            <td>
                                                <strong>
                                                    {{ $network['name'] ?? 'Sin nombre' }}
                                                </strong>
                                            </td>

                                            <td>
                                                {{ $network['radio_model_name'] ?? '—' }}
                                            </td>

                                            <td>
                                                @foreach(
                                                    ($network['configuration'] ?? [])
                                                    as $key => $value
                                                )
                                                    @if(filled($value))
                                                        <span>
                                                            {{
                                                                match ($key) {
                                                                    'channel' => 'Canal',
                                                                    'block' => 'Bloque',
                                                                    'frequency' => 'Frecuencia',
                                                                    default => ucfirst($key),
                                                                }
                                                            }}:
                                                            {{ $value }}
                                                            {{ $key === 'frequency'
                                                                ? ' MHz'
                                                                : '' }}
                                                        </span>
                                                    @endif
                                                @endforeach
                                            </td>

                                            <td>
                                                {{ $network['notes'] ?? '—' }}
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </details>
            @endif

            @if(filled($addonPackageUrl))
                <section id="addons" class="event-detail__section">
                    <header>
                        <span>Addons</span>
                    </header>
                    <div class="event-detail__addon-package">
                        <div>
                            <strong>Paquete de addons de Reforger</strong>
                            <p>Abre el paquete configurado para esta actividad.</p>
                        </div>
                        <a href="{{ $addonPackageUrl }}" target="_blank" rel="noopener noreferrer" class="btn btn-outline">
                            Abrir paquete ↗
                        </a>
                    </div>
                </section>
            @elseif($addons->isNotEmpty())
                @include('partials.activity-addons')
            @endif

            @include('events.partials.orbat-departure')

            <dialog class="event-unregister-dialog" data-event-unregister-dialog>
                <form method="dialog" class="event-unregister-dialog__panel">
                    <header>
                        <div>
                            <span>Desapuntarse del ORBAT</span>
                            <small data-event-unregister-slot></small>
                        </div>
                        <button type="button" class="event-unregister-dialog__close" data-event-unregister-cancel aria-label="Cerrar">×</button>
                    </header>

                    <label for="event-unregister-reason-text">Motivo</label>
                    <textarea
                        id="event-unregister-reason-text"
                        rows="4"
                        maxlength="1000"
                        placeholder="Indica por qué te desapuntas (obligatorio)."
                        required
                        data-event-unregister-text
                    ></textarea>
                    <p>El motivo es obligatorio y se publicará en los comentarios del evento.</p>

                    <footer>
                        <button type="button" class="btn btn-outline" data-event-unregister-cancel>Cancelar</button>
                        <button type="button" class="btn event-unregister-dialog__confirm" data-event-unregister-confirm>Desapuntarme</button>
                    </footer>
                </form>
            </dialog>

            @if(auth()->check() && ! $isReadOnly && $event->eventStatus?->name === 'ACTIVO')
                <dialog class="event-unregister-dialog" data-reservation-warning-dialog>
                    <form method="dialog" class="event-unregister-dialog__panel">
                        <header>
                            <div><span>Hay personas en reserva</span><small data-reservation-warning-slot></small></div>
                            <button type="submit" formnovalidate value="cancel" class="event-unregister-dialog__close" aria-label="Cerrar">×</button>
                        </header>
                        <p>Este listado de personas está en reserva, ¿seguro que quieres apuntarte?</p>
                        <ul class="event-reservation-warning__names" data-reservation-warning-names></ul>
                        <label for="reservation-override-reason">Motivo</label>
                        <textarea id="reservation-override-reason" rows="4" maxlength="1000" required placeholder="Indica por qué te apuntas pese a haber personas en reserva."></textarea>
                        <p>El motivo es obligatorio y se publicará en los comentarios del evento.</p>
                        <footer>
                            <button type="submit" formnovalidate value="cancel" class="btn btn-outline">Cancelar</button>
                            <button type="submit" value="confirm" class="btn">Apuntarme de todas formas</button>
                        </footer>
                    </form>
                </dialog>
            @endif

            @include('events.partials.orbat-comments')
        </div>
    </article>
@endsection
