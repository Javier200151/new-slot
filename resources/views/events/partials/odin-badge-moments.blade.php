@if(count($moments))
    <details class="sqa-odin-moments">
        <summary>Ver momentos registrados ({{ count($moments) }})</summary>
        @foreach($moments as $moment)
            <a href="{{ route('odin.index', ['grabacion' => $moment['recording'], 't' => $moment['start'], 'jugador' => $moment['player'] ?? null]) }}" target="_blank" rel="noopener noreferrer">
                <strong>{{ $moment['time'] }}</strong> · {{ $moment['label'] }} ↗
            </a>
        @endforeach
    </details>
@endif
