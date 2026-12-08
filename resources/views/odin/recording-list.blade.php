<div class="space-y-2">
    @forelse($recordings as $recording)
        @php
            $start = $recording->started_at ? \Carbon\CarbonImmutable::parse($recording->started_at, 'UTC')->setTimezone(config('app.timezone')) : null;
            $seconds = max(0, (int) round($recording->duration_seconds));
            $duration = sprintf('%02d:%02d:%02d', intdiv($seconds, 3600), intdiv($seconds % 3600, 60), $seconds % 60);
        @endphp
        <div class="rounded-lg border border-gray-200 p-3 dark:border-white/10">
            <a class="font-semibold text-primary-600 dark:text-primary-400 underline" href="{{ \App\Services\Odin\OdinRecordingLinks::url($recording) }}" target="_blank" rel="noopener noreferrer">{{ $recording->title ?: 'Grabación ODIN' }} ↗</a>
            <div class="text-sm text-gray-500 dark:text-gray-400">
                {{ $start?->format('d/m/Y H:i:s') ?? 'Inicio desconocido' }} · {{ $duration }} · {{ $recording->closed ? 'Finalizada' : 'Sin cierre registrado' }}
                @if($recording->is_hidden) · Oculta al público @endif
                @if($recording->event_date) · Evento: {{ \Carbon\CarbonImmutable::parse($recording->event_date, config('app.timezone'))->format('d/m/Y H:i') }} @endif
            </div>
        </div>
    @empty
        <p class="text-sm text-gray-500">No hay grabaciones disponibles.</p>
    @endforelse
</div>
