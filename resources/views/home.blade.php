@php
    $homeSections = array_values(array_filter($settings->orderedSections(), fn ($section) => $section !== 'awards' || ($clipYearContest && $clipYearWinners->isNotEmpty())));
    $sectionAnchors = ['news' => 'actualidad', 'awards' => 'clip-awards-results', 'instagram' => 'home-instagram', 'photos' => 'home-photos', 'vods' => 'vods'];
    $authModal = request()->query('modal') ?? old('auth_form');
@endphp

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <meta
        name="description"
        content="Squad ALPHA, comunidad de simulación militar centrada en el realismo, la disciplina y el trabajo en equipo."
    >

    <title>
        {{ config('app.name', 'New Slot') }}
    </title>

    <link
        rel="stylesheet"
        href="{{ asset('css/landing.css') }}?v={{ filemtime(public_path('css/landing.css')) }}"
    >
    <link rel="stylesheet" href="{{ asset('css/bbcode.css') }}?v={{ filemtime(public_path('css/bbcode.css')) }}">
</head>

<body
    class="landing-body"
    data-open-auth-modal="{{ $authModal }}"
>
    @if(session('birthday_celebration'))
        <div class="birthday-celebration" data-birthday-celebration>
            <div class="birthday-message">
                <strong>🎂 Feliz cumpleaños, {{ session('birthday_celebration')['nick'] ?? auth()->user()?->nick }}</strong>
                <span>Squad Alpha te desea un gran día.</span>
            </div>
        </div>
    @endif
    @include('partials.public-header')

    <main>

        {{-- PORTADA --}}
        <section id="inicio" class="minimal-hero">

            <div class="hero-grid" aria-hidden="true"></div>

            <div class="container minimal-hero__content">

                <div class="hero-emblem" aria-hidden="true">

                    <div class="hero-emblem__logo">
                        <img
                            src="{{ asset('images/sqa-shield-white.png') }}"
                            alt="Escudo Squad Alpha"
                        >
                    </div>
                </div>

                <span class="hero-kicker">
                    Comunidad de simulación militar
                </span>

                <h1 class="hero-title hero-title--recruitment">
                    <span class="hero-title__line hero-title__line--primary">ALÍSTATE</span>
                    <span class="hero-title__line hero-title__line--secondary">A SQUAD ALPHA</span>
                </h1>

                <p class="hero-motto">
                    Simulación
                    <span></span>
                    Disciplina
                    <span></span>
                    Equipo
                </p>

                <p class="hero-description">
                    Da el paso y entra en una comunidad de simulación militar
                    en Arma 3 y Arma REFORGER.
                </p>

                <div class="hero-actions">
                    @guest
                        <a
                            href="#alistamiento"
                            class="btn btn-primary btn-hero {{ $settings->recruitment_open ? 'is-recruitment-open' : 'is-recruitment-closed' }}"
                        >
                            <span class="btn-hero__status-dot" aria-hidden="true"></span>
                            <span>{{ $settings->recruitment_open ? 'Alístate' : 'Alistamiento cerrado' }}</span>
                            <span aria-hidden="true">→</span>
                        </a>
                    @else
                        <div class="member-session-stack">
                            <div class="member-status">
                                <span class="member-status__indicator"></span>

                                Sesión iniciada como

                                <strong>
                                    {{ auth()->user()->nick }}
                                </strong>
                            </div>

                            @include('partials.profile-completion', [
                                'profileCompletion' => $profileCompletion,
                                'variant' => 'home',
                            ])
                        </div>
                    @endguest
                </div>

                <a href="#{{ $sectionAnchors[$homeSections[0]] }}" class="scroll-indicator">
                    <span>Conoce Squad ALPHA</span>
                    <span class="scroll-indicator__line"></span>
                </a>

            </div>
        </section>

        {{-- Secciones ordenables; la portada y el contacto permanecen fijos. --}}
        @foreach($homeSections as $section)
            @php($sectionNumber = str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT))
            @switch($section)
                @case('news')
                    @include('home.sections.news')
                    @break
                @case('awards')
                    @include('clips.partials.home-awards')
                    @break
                @case('instagram')
                    @include('home.sections.instagram')
                    @break
                @case('photos')
                    @include('home.sections.photos')
                    @break
                @case('vods')
                    @include('home.sections.vods')
                    @break
            @endswitch
        @endforeach

        {{-- CONTACTO / ALISTAMIENTO --}}
        <section id="alistamiento" class="home-contact-section">
            <div class="container home-contact-layout">
                <div class="home-contact-intro">
                    <span class="section-index">{{ str_pad((string) (count($homeSections) + 1), 2, '0', STR_PAD_LEFT) }}</span>
                    <span class="section-label">Contacto</span>

                    <h2>
                        {{ $settings->recruitment_open
                            ? '¿Quieres formar parte de Squad ALPHA?'
                            : '¿Quieres hablar con Squad ALPHA?' }}
                    </h2>

                    <p>
                        @if($settings->recruitment_open)
                            El alistamiento está abierto. Puedes enviarnos una consulta o marcar tu mensaje como solicitud de alistamiento y completar los requisitos.
                        @else
                            El alistamiento está cerrado actualmente, pero puedes enviarnos cualquier consulta desde este formulario.
                        @endif
                    </p>

                    <div class="recruitment-state {{ $settings->recruitment_open ? 'is-open' : 'is-closed' }}">
                        <span class="recruitment-state__dot"></span>
                        <div>
                            <strong>Alistamiento {{ $settings->recruitment_open ? 'abierto' : 'cerrado' }}</strong>
                            <small>{{ $settings->recruitment_open ? 'Aceptando nuevas solicitudes' : 'Solo consultas generales' }}</small>
                        </div>
                    </div>

                    <a href="{{ route('pages.show', 'faqs') }}" class="home-faq-cta">
                        <span class="home-faq-cta__icon" aria-hidden="true">?</span>
                        <span class="home-faq-cta__copy">
                            <small>Antes de escribirnos</small>
                            <strong>Preguntas frecuentes</strong>
                            <span>Consulta las FAQs de Squad ALPHA</span>
                        </span>
                        <span class="home-faq-cta__arrow" aria-hidden="true">→</span>
                    </a>
                </div>

                <div class="home-contact-panel">
                    @if(session('contact_status'))
                        <div class="contact-alert contact-alert--success">{{ session('contact_status') }}</div>
                    @endif

                    @if($errors->any() && old('contact_form'))
                        <div class="contact-alert contact-alert--error">
                            <strong>Revisa el formulario.</strong>
                            <ul>
                                @foreach($errors->all() as $error)
                                    <li>{{ $error }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <form action="{{ route('public.contact.store') }}" method="POST" class="recruitment-form" data-recruitment-form>
                        @csrf
                        <input type="hidden" name="contact_form" value="1">
                        <div class="contact-honeypot" aria-hidden="true">
                            <label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label>
                        </div>

                        <div class="form-grid">
                            <label class="form-field">
                                <span>Nick</span>
                                <input
                                    type="text"
                                    name="nickname"
                                    value="{{ old('nickname', auth()->user()?->nick) }}"
                                    maxlength="80"
                                    required
                                    autocomplete="nickname"
                                    placeholder="Cómo te conocemos en la comunidad"
                                >
                            </label>

                            <label class="form-field">
                                <span>Email *</span>
                                <input type="email" name="email" value="{{ old('email', auth()->user()?->email) }}" required autocomplete="email">
                            </label>

                            <div class="form-field form-field--full">
                                @include('partials.bbcode-editor', [
                                    'id' => 'contact-message',
                                    'name' => 'message',
                                    'label' => 'Mensaje',
                                    'value' => old('message'),
                                    'rows' => 6,
                                    'maxlength' => 6000,
                                    'required' => true,
                                ])
                            </div>
                        </div>

                        @if($settings->recruitment_open)
                            <div class="recruitment-toggle-block">
                                <label class="form-check form-check--primary">
                                    <input type="checkbox" name="is_recruitment" value="1" @checked(old('is_recruitment')) data-recruitment-toggle>
                                    <span>
                                        <strong>Marcar en caso de ser una solicitud de alistamiento</strong>
                                        <small>Al marcarlo se activan los requisitos de ingreso.</small>
                                    </span>
                                </label>
                            </div>

                            <div class="recruitment-fields" data-recruitment-fields @if(!old('is_recruitment')) hidden @endif>
                                @include('partials.recruitment-form-fields')
                            </div>
                        @endif

                        <div class="privacy-block">
                            <h3>Política de privacidad</h3>
                            <label class="form-check">
                                <input type="checkbox" name="accepted_privacy" value="1" required @checked(old('accepted_privacy'))>
                                <span>He leído y acepto la <a href="{{ url('/politica-de-privacidad') }}" target="_blank">política de privacidad</a>.</span>
                            </label>

                            <h3>Consentimiento de contacto</h3>
                            <label class="form-check">
                                <input type="checkbox" name="accepted_contact" value="1" required @checked(old('accepted_contact'))>
                                <span>Acepto que mis datos podrán ser usados para informarme o contactarme, siendo la base legal mi consentimiento.</span>
                            </label>
                        </div>

                        <button type="submit" class="btn btn-primary contact-submit">
                            Enviar <span aria-hidden="true">→</span>
                        </button>
                    </form>
                </div>
            </div>
        </section>

    </main>

    @include('partials.public-footer', [
        'footerLinkUrl' => '#inicio',
        'footerLinkLabel' => 'Volver arriba ↑',
    ])

    @include('partials.auth-modals')
    @include('partials.streamer-auto-notice')

    <script
        src="{{ asset('js/landing.js') }}"
        defer
    ></script>
    <script src="{{ asset('js/bbcode-editor.js') }}?v={{ filemtime(public_path('js/bbcode-editor.js')) }}" defer></script>

</body>
</html>
