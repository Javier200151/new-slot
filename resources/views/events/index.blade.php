@extends('layouts.metopas')

@section('title', 'Eventos')

@section('meta-description', 'Calendario de eventos y actividades de Squad ALPHA.')

@section('body-class', 'events-body')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/events.css') }}?v={{ filemtime(public_path('css/events.css')) }}">
@endpush

@section('content')
    <section class="events-hero">
        <div class="container">
            {{-- <span class="events-kicker">Agenda operativa</span> --}}
            <h1>Eventos</h1>
            <p>Consulta los próximas actividades y el histórico de eventos finalizados.</p>
            @auth
                @if(auth()->user()->status?->name === 'ACTIVO' || auth()->user()->hasRole('admin'))
                    <a @class(['event-news-link', 'event-news-link--read' => ! ($hasUnreadEventNews ?? false)]) href="{{ route('events.news') }}">
                        <span aria-hidden="true">{{ ($hasUnreadEventNews ?? false) ? '✱' : '✓' }}</span> Nuevos mensajes
                    </a>
                @endif
            @endauth
        </div>
    </section>

    <section class="events-calendar-section" aria-labelledby="calendar-title">
        <div class="container">
            <header class="events-calendar-header">
                <div>
                    <span>Calendario</span>
                    <h2 id="calendar-title">{{ $monthName }} {{ $year }}</h2>
                </div>

                <div class="events-calendar-controls">
                    <a
                        href="{{ route('events.index', array_filter([
                            'month' => $previousMonth->month,
                            'year' => $previousMonth->year,
                            'type' => $selectedTypeId,
                        ])) }}"
                        class="events-calendar-arrow"
                        aria-label="Mes anterior"
                    >
                        ←
                    </a>

                    <form method="GET" action="{{ route('events.index') }}" class="events-month-form">
                        @if($selectedTypeId)
                            <input type="hidden" name="type" value="{{ $selectedTypeId }}">
                        @endif

                        <label>
                            <span class="sr-only">Mes</span>
                            <select name="month">
                                @foreach($monthNames as $monthNumber => $availableMonthName)
                                    <option value="{{ $monthNumber }}" @selected($monthNumber === $month)>
                                        {{ $availableMonthName }}
                                    </option>
                                @endforeach
                            </select>
                        </label>

                        <label>
                            <span class="sr-only">Año</span>
                            <input type="number" name="year" value="{{ $year }}" min="2000" max="2100">
                        </label>

                        <button type="submit">Ir</button>
                    </form>

                    <a
                        href="{{ route('events.index', array_filter([
                            'month' => $nextMonth->month,
                            'year' => $nextMonth->year,
                            'type' => $selectedTypeId,
                        ])) }}"
                        class="events-calendar-arrow"
                        aria-label="Mes siguiente"
                    >
                        →
                    </a>
                </div>
            </header>

            <div class="events-calendar-scroll">
                <div class="events-calendar">
                    @foreach(['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'] as $weekday)
                        <div class="events-calendar__weekday">{{ $weekday }}</div>
                    @endforeach

                    @foreach($calendarDays as $calendarDay)
                        <div @class([
                            'events-calendar__day',
                            'is-outside' => ! $calendarDay['is_current_month'],
                            'is-today' => $calendarDay['is_today'],
                        ])>
                            <time datetime="{{ $calendarDay['date']->toDateString() }}">
                                {{ $calendarDay['date']->day }}
                            </time>

                            @if($calendarDay['is_current_month'])
                                <div class="events-calendar__items">
                                    @foreach($calendarDay['events'] as $event)

                                        @php
                                            $isCancelled =
                                                $event->isCancelled();
                                            $isDraft = strtoupper(trim((string) $event->eventStatus?->name)) === 'BORRADOR';
                                        @endphp

                                        <div
                                            @class([
                                                'events-calendar__event',
                                                'is-cancelled' => $isCancelled,
                                                'is-draft' => $isDraft,
                                            ])
                                            @style([
                                                '--event-color: '
                                                . ($event->activity?->activityType?->color ?? '')
                                                => filled(
                                                    $event->activity?->activityType?->color
                                                ),
                                                'opacity: .48; filter: grayscale(1); pointer-events: none; cursor: default;'
                                                    => $isCancelled,
                                            ])
                                        >
                                            @if($isCancelled)
                                                <div
                                                    class="events-calendar__event-main"
                                                    title="Evento cancelado: {{ $event->name ?: $event->activity?->name }}"
                                                >
                                            @else
                                                <a
                                                    href="{{ route('events.show', $event) }}"
                                                    class="events-calendar__event-main"
                                                    title="{{ $event->name ?: $event->activity?->name }}"
                                                >
                                            @endif

                                                @if(
                                                    $event->activity?->period?->ico
                                                    || $event->activity?->platform?->image
                                                )

                                                    <span
                                                        class="events-calendar__icons"
                                                        aria-hidden="true"
                                                    >

                                                        @if($event->activity?->period?->ico)

                                                            <img
                                                                src="{{ asset(
                                                                    'storage/'
                                                                    . $event->activity->period->ico
                                                                ) }}"
                                                                alt=""
                                                                width="17"
                                                                height="17"
                                                                style="width:17px;height:17px;max-width:17px;max-height:17px;object-fit:contain;"
                                                            >

                                                        @endif


                                                        @if($event->activity?->platform?->image)

                                                            <img
                                                                src="{{ asset(
                                                                    'storage/'
                                                                    . $event->activity->platform->image
                                                                ) }}"
                                                                alt=""
                                                                width="17"
                                                                height="17"
                                                                style="width:17px;height:17px;max-width:17px;max-height:17px;object-fit:contain;"
                                                            >

                                                        @endif

                                                    </span>

                                                @endif


                                                <span class="events-calendar__event-name">
                                                    {{ $event->name ?: $event->activity?->name }}
                                                </span>
                                                @if($unreadEventActivity[$event->id] ?? false)
                                                    <span class="events-calendar__new-activity" title="Nuevos comentarios o inscripciones desde tu última visita" aria-label="Novedades desde tu última visita">✱</span>
                                                @endif

                                            @if($isCancelled)
                                                </div>
                                            @else
                                                </a>
                                            @endif


                                        </div>

                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>

    <section class="events-list-section" aria-labelledby="events-list-title">
        <div class="container">
            <header class="events-list-header">
                <div>
                    <span>Listado de eventos</span>
                    <h2 id="events-list-title">{{ $listedEvents->count() }} {{ $listedEvents->count() === 1 ? 'evento encontrado' : 'eventos encontrados' }}</h2>
                </div>

                <form method="GET" action="{{ route('events.index') }}" class="events-filters">
                    <input type="hidden" name="month" value="{{ $month }}">
                    <input type="hidden" name="year" value="{{ $year }}">

                    <label>
                        <span>Tipo de evento</span>
                        <select name="type">
                            <option value="">Todos los tipos</option>
                            @foreach($activityTypes as $activityType)
                                <option value="{{ $activityType->id }}" @selected($selectedTypeId === $activityType->id)>
                                    {{ $activityType->name }}
                                </option>
                            @endforeach
                        </select>
                    </label>

                    <label>
                        <span>Fecha inicial</span>
                        <input type="date" name="date_from" value="{{ $selectedDateFrom }}">
                    </label>

                    <label>
                        <span>Fecha final</span>
                        <input type="date" name="date_to" value="{{ $selectedDateTo }}">
                    </label>

                    <button type="submit" class="btn btn-primary">Filtrar</button>

                    @if($hasListFilters)
                        <a href="{{ route('events.index', ['month' => $month, 'year' => $year]) }}" class="events-filters__clear">
                            Limpiar
                        </a>
                    @endif
                </form>
            </header>

            @if($listedEvents->isEmpty())
                <div class="events-empty">
                    <strong>Sin eventos</strong>
                    <p>No hay eventos que coincidan con los filtros seleccionados.</p>
                </div>
            @else
                <div class="events-list">
                    @php
                        app(\App\Services\Odin\OdinRecordingLinks::class)->prime(collect($listedEvents)->pluck('activity_id'));
                    @endphp
                    @foreach($listedEvents as $event)
                        @include('events.partials.card', ['event' => $event])
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
