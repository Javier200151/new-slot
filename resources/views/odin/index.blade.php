@extends('layouts.metopas')

@section('title', 'ODIN')
@section('meta-description', 'Grabaciones de eventos de Arma 3.')
@push('styles')
    <link rel="stylesheet" href="{{ asset('css/odin.css') }}?v={{ filemtime(public_path('css/odin.css')) }}">
@endpush
@section('content')
    <section class="odin-shell container" data-odin-catalog="{{ route('odin.recordings.index') }}">
        <header class="odin-header">
            <p class="odin-kicker">Centro de operaciones</p>
            <h1>ODIN</h1>
            <p>Grabaciones de eventos de Arma 3.</p>
        </header>
        <div class="odin-panel">
            <h2>Grabaciones</h2>
            <p data-odin-status role="status">Cargando grabaciones…</p>
            <div data-odin-list></div>
            <button type="button" class="odin-button" data-odin-next hidden>Ver más</button>
        </div>
        <div class="odin-panel">
            <h2>Visor</h2>
            <p>El visor y la importación de RPT estarán disponibles cuando termine la integración.</p>
        </div>
    </section>
@endsection
@push('scripts')
    <script defer src="{{ asset('js/odin-catalog.js') }}?v={{ filemtime(public_path('js/odin-catalog.js')) }}"></script>
@endpush
