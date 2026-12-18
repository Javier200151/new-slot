@extends('layouts.metopas')

@section(
    'title',
    'Perfil de ' . $user->nick
)

@section(
    'meta-description',
    'Perfil público de '
    . $user->nick
    . ' en Squad ALPHA.'
)

@push('styles')
    <link
        rel="stylesheet"
        href="{{ asset('css/users.css') }}?v={{ filemtime(public_path('css/users.css')) }}"
    >
    <link rel="stylesheet" href="{{ asset('css/sqa-statistics.css') }}?v={{ filemtime(public_path('css/sqa-statistics.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/sqa-statistics-badges.css') }}?v={{ filemtime(public_path('css/sqa-statistics-badges.css')) }}">
    <script defer src="{{ asset('js/sqa-statistics-badges.js') }}?v={{ filemtime(public_path('js/sqa-statistics-badges.js')) }}"></script>
@endpush

@section('body-class', 'public-user-body')

@section('content')

    @php
        $avatar = $user->image
            ? asset('storage/' . $user->image)
            : asset('images/sqa-shield-white.png');

        $sqaGroups = $user->sqaGroups
            ->sortBy('display_order')
            ->values();

        $quote = trim((string) $user->quote);
    @endphp


    <article class="public-user-profile">
        <div class="container public-user-profile__container">

            <nav
                class="public-user-profile__breadcrumb"
                aria-label="Migas de pan"
            >
                <a href="{{ route('users.index') }}">
                    Usuarios
                </a>

                <span>/</span>

                <span>
                    {{ $user->nick }}
                </span>
            </nav>


            <section class="public-user-hero">

                <div class="public-user-hero__avatar">
                    <img
                        src="{{ $avatar }}"
                        alt="Imagen de {{ $user->nick }}"
                    >
                </div>

                <div class="public-user-hero__content">

                    <span class="users-kicker">
                        PERFIL SQUAD ALPHA
                    </span>

                    <h1
                        style="--member-group-color: {{ $user->getFrontendColor() }};"
                    >
                        {{ $user->nick }}
                    </h1>
                    @if($sqaGroups->isNotEmpty())

                        <div
                            class="public-user-groups"
                            aria-label="Grupos SQA"
                        >

                            @foreach($sqaGroups as $group)

                                @php
                                    $isMainGroup = (bool) $group->pivot?->main;
                                @endphp

                                <span
                                    class="public-user-group-badge {{ $isMainGroup ? 'is-main' : '' }}"
                                    style="--group-color: {{ $group->color ?: '#f59e0b' }};"
                                    @if($isMainGroup)
                                        title="{{ $group->name }} · Grupo principal"
                                    @else
                                        title="{{ $group->name }}"
                                    @endif
                                >

                                    @if($isMainGroup)
                                        <span
                                            class="public-user-group-badge__star"
                                            aria-hidden="true"
                                        >
                                            ★
                                        </span>
                                    @endif

                                    {{ $group->name }}

                                </span>

                            @endforeach

                        </div>

                    @endif
                    <div class="public-user-hero__badges">

                        @if($user->status)
                            <span>
                                {{ $user->status->name }}
                            </span>
                        @endif

                    </div>


                    @if($quote !== '')
                        <blockquote class="bbcode-rich forum-rich">
                            {!! \App\Support\BbcodeMarkup::render($quote) !!}
                        </blockquote>
                    @endif

                </div>

            </section>


            <div class="public-user-grid">

                <section class="public-user-card {{ $veterancyLevel ? 'veterancy-border--' . $veterancyLevel : '' }}">
                    <header>
                        <span>INFORMACIÓN SQA</span>
                        <h2>Datos del miembro</h2>
                    </header>

                    <dl>
                        <div>
                            <dt>Estado</dt>

                            <dd>
                                {{ $user->status?->name
                                    ?? 'Sin estado'
                                }}
                            </dd>
                        </div>

                        <div>
                            <dt>Promo</dt>

                            <dd>
                                {{ $user->promo_id
                                    ? '#'
                                        . $user->promo_id
                                    : 'Sin promo'
                                }}
                            </dd>
                        </div>

                        <div>
                            <dt>Miembro desde</dt>

                            <dd>
                                {{ $user->member_at
                                    ?->format('d/m/Y')
                                    ?? 'No indicado'
                                }}
                            </dd>
                        </div>

                        <div>
                            <dt>Tutor</dt>
                            <dd>
                                @php
                                    $tutor = $user->currentRecruitmentPeriod?->tutor ?? $user->tutor;
                                @endphp
                                @if($tutor)
                                    <a href="{{ route('users.show', ['user' => $tutor->nick]) }}">{{ $tutor->nick }}</a>
                                @else
                                    Sin tutor asignado
                                @endif
                            </dd>
                        </div>

                        @include('partials.veterancy-duration-rows')
                    </dl>
                </section>


                <section class="public-user-card">
                    <header>
                        <span>RECONOCIMIENTOS</span>

                        <h2>
                            Metopas
                            <small>
                                {{ $user->metopas->count() }}
                            </small>
                        </h2>
                    </header>

                    @if($user->metopas->isEmpty())

                        <div class="public-user-metopas__empty">
                            Este usuario todavía no tiene
                            metopas.
                        </div>

                    @else

                        <div class="public-user-metopas">

                            @foreach($user->metopas as $metopa)

                                <a
                                    href="{{ route(
                                        'metopas.show',
                                        $metopa
                                    ) }}"
                                    title="{{ $metopa->name }}"
                                >
                                    @if($metopa->image)
                                        <img
                                            src="{{ asset(
                                                'storage/'
                                                . $metopa->image
                                            ) }}"
                                            alt="{{ $metopa->name }}"
                                            loading="lazy"
                                        >
                                    @endif

                                    <span>
                                        {{ $metopa->name }}
                                    </span>
                                </a>

                            @endforeach

                        </div>

                    @endif

                </section>

            </div>


            @if($memberStats !== null)
                @include('statistics.member')
            @else
                @include('statistics.badges')
                @if(\App\Models\StatisticsSetting::current()->is_enabled && \App\Models\StatisticsSetting::current()->show_user_profiles)
                    @include('statistics.streak')
                @endif
            @endif

            @if(
                $user->firma
                && $user->status?->name !== 'USUARIO'
            )
                <section class="public-user-signature">

                    <header class="public-user-signature__header">
                        <div>
                            <span>FIRMA SQA</span>

                            <h2>
                                Firma
                            </h2>
                        </div>

                        <a
                            href="{{ $user->getSignatureUrl() }}"
                            target="_blank"
                            rel="noopener noreferrer"
                        >
                            Abrir
                        </a>
                    </header>

                    <div class="public-user-signature__preview">
                        <iframe
                            src="{{ $user->getSignatureUrl() }}?fit=1"
                            title="Firma de {{ $user->nick }}"
                            scrolling="no"
                            loading="lazy"
                        ></iframe>
                    </div>

                </section>
            @endif


            <div class="public-user-profile__back">
                <a
                    href="{{ route('users.index') }}"
                    class="btn btn-outline"
                >
                    ← Volver a usuarios
                </a>
            </div>

        </div>
    </article>

@endsection