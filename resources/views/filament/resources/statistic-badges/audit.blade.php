{{-- Admin-only Livewire form component. Never exposes private GLOBAL coordinates to the public frontend. --}}
<div class="space-y-4" style="min-width:0">
    <div class="flex flex-wrap items-end gap-3">
        <div class="min-w-60 flex-1">
            <label for="badge-audit-user" class="block text-sm font-medium mb-1">Jugador para revisar</label>
            <select id="badge-audit-user" wire:model.live.number="auditUserId" class="w-full rounded-lg border px-3 py-2 bg-transparent">
                <option value="">Selecciona un jugador</option>
                @foreach($this->auditUsers() as $userId => $nick)
                    <option value="{{ $userId }}">{{ $nick }}</option>
                @endforeach
            </select>
        </div>
        <p class="text-xs opacity-70">Auditoría del criterio y filtros <strong>guardados</strong>. Guarda antes de comprobar cambios nuevos.</p>
    </div>
    @if($this->auditUserId)
        @php($audit = $this->auditReport())
        @if($audit)
            <div class="rounded-xl border p-4 flex flex-wrap items-center justify-between gap-3">
                <div><strong>{{ $audit['label'] }}</strong><p class="text-xs opacity-70">{{ $audit['events'] }} registros u operativos utilizados por la métrica</p></div>
                <div class="text-right"><strong class="text-xl">{{ number_format($audit['total'],2,',','.') }}</strong><p class="text-xs opacity-70">Valor calculado del ranking</p></div>
            </div>
            @if($audit['message'])
                <p class="rounded-lg border p-3 text-sm">{{ $audit['message'] }}</p>
            @endif
            <div class="space-y-2">
                @forelse($audit['entries'] as $entry)
                    <details wire:key="audit-{{ $loop->index }}-{{ $entry['event_id'] }}" class="rounded-xl border px-4 py-3" @if($loop->first) open @endif>
                        <summary class="cursor-pointer">
                            <span class="font-semibold">{{ $entry['activity'] }}</span>
                            <span class="text-xs opacity-65"> · {{ \Carbon\CarbonImmutable::parse($entry['date'])->format('d/m/Y H:i') }}</span>
                            <span class="float-right font-semibold">{{ number_format((float)$entry['value'], 2, ',', '.') }}</span>
                        </summary>
                        <div class="mt-3 space-y-2 text-sm">
                            <p><span class="opacity-60">Origen:</span> {{ $entry['source'] }}</p>
                            <p>{{ $entry['reason'] }}</p>
                            @if($entry['revision_id'])
                                <p class="text-xs opacity-60">Revisión ODIN: {{ $entry['revision_id'] }}</p>
                            @endif
                            @forelse($entry['proof'] as $proof)
                                <div class="flex items-start gap-3 rounded-lg border px-3 py-2">
                                    <span class="shrink-0 font-semibold">
                                        @if(isset($proof['t']) && is_numeric($proof['t']))
                                            {{ sprintf('%02d:%02d', intdiv((int)$proof['t'], 60), (int)$proof['t'] % 60) }}
                                        @else
                                            Histórico
                                        @endif
                                    </span>
                                    <span>{{ $proof['detail'] ?? 'Evento registrado' }}
                                        @if(isset($proof['related_user']))
                                            · {{ $proof['related_nick'] ?? 'Jugador no disponible' }}
                                        @endif
                                    </span>
                                    @if(isset($proof['value']))
                                        <span class="ml-auto whitespace-nowrap">{{ $proof['value'] }}</span>
                                    @endif
                                </div>
                            @empty
                                <p class="text-xs opacity-70">Sin evidencias individuales por minuto disponibles. Para grabaciones anteriores, utiliza «Recalcular esta actividad» en ODIN — Grabaciones.</p>
                            @endforelse
                        </div>
                    </details>
                @empty
                    <p class="text-sm opacity-70">No hay actividades que aporten puntos al criterio con los filtros actuales.</p>
                @endforelse
            </div>
        @endif
    @endif
</div>
