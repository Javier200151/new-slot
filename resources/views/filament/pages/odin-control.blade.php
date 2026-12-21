<x-filament-panels::page>
    @php($state = $this->overview())
    @if(!$state['ready'])
        <x-filament::section>Ejecuta las migraciones de ODIN para habilitar este panel.</x-filament::section>
    @else
        <div wire:poll.20s class="space-y-6">
            <x-filament::section>
                <x-slot name="heading">Comprobación automática GLOBAL</x-slot>
                <p class="text-sm text-gray-500 dark:text-gray-400">El sistema compara los registros GLOBAL originales con la revisión publicada. Solo reintenta automáticamente enriquecimientos íntegros y autenticados. Un original sin GLOBAL requiere recuperar la copia correcta, no reprocesar repetidamente el mismo archivo.</p>
                <div class="mt-3 flex flex-wrap items-center gap-3">
                    <x-filament::button wire:click="verifyGlobal" wire:loading.attr="disabled">Verificar GLOBAL ahora</x-filament::button>
                    @foreach(['correcto'=>'Correctas','reintento_encolado'=>'Reintentos','sin_global_origen'=>'Sin GLOBAL en origen','requiere_revision'=>'Revisión manual','error_comprobacion'=>'Errores'] as $key=>$label)
                        <span class="text-sm">{{ $label }}: <strong>{{ $state['counts'][$key] ?? 0 }}</strong></span>
                    @endforeach
                </div>
            </x-filament::section>
            <x-filament::section>
                <x-slot name="heading">Estadísticas ODIN</x-slot>
                <p class="text-sm text-gray-500 dark:text-gray-400">Actualiza hasta tres revisiones pendientes sin solicitar archivos históricos (equivalente a <code>php artisan estadisticas:actualizar --limit=3 --sin-restaurar</code>). Después recalcula las insignias. Para una actividad concreta utiliza su botón individual.</p>
                <p class="mt-2 text-sm">Sesiones estadísticas: <strong>{{ $state['stat_sessions'] }}</strong> · Registros de jugadores: <strong>{{ $state['stat_players'] }}</strong></p>
                <div class="mt-3"><x-filament::button wire:click="updateStatistics" wire:loading.attr="disabled">Actualizar estadísticas</x-filament::button></div>
            </x-filament::section>
            <x-filament::section>
                <x-slot name="heading">Grabaciones recientes</x-slot>
                <div class="space-y-3">
                    @forelse($state['rows'] as $r)
                        @php($statsOK = $r->stat_revision === $r->revision_id && (int)$r->stat_algorithm === $state['statistics_version'])
                        <div wire:key="odin-record-{{ $r->recording_id }}" class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-3 dark:border-gray-700">
                            <div class="min-w-0 flex-1">
                                <p class="font-semibold break-words">{{ $r->title }}</p>
                                <p class="text-xs text-gray-500">{{ $r->started_at }} · Evento: {{ $r->operation_id ?? 'No vinculado' }} · Importación: {{ $r->import_status }} · Revisión: {{ $r->revision_status }}</p>
                                <p class="text-sm">GLOBAL: <strong>{{ $r->global_status ?? 'Sin comprobar' }}</strong> · Original: {{ $r->source_global ?? '—' }} · Publicado: {{ $r->published_global ?? '—' }} · Reintentos: {{ $r->attempts ?? 0 }}</p>
                                <p class="text-sm">Estadísticas: <strong>{{ $statsOK ? 'Actualizadas' : 'Pendientes / versión anterior' }}</strong></p>
                                @if($r->detail)<p class="text-xs text-danger-500">{{ $r->detail }}</p>@endif
                            </div>
                            <x-filament::button color="gray" size="sm" wire:click="updateRecording('{{ $r->recording_id }}')" wire:loading.attr="disabled">Recalcular esta actividad</x-filament::button>
                        </div>
                    @empty
                        <p>No hay grabaciones publicadas.</p>
                    @endforelse
                </div>
            </x-filament::section>
            @if($state['import_errors']->count())
                <x-filament::section>
                    <x-slot name="heading">Importaciones en error (original privado conservado)</x-slot>
                    @foreach($state['import_errors'] as $error)
                        <div class="border-b border-gray-200 pb-2 dark:border-gray-700">
                            <p class="text-sm font-medium">{{ $error->created_at }} · {{ $error->id }}</p>
                            <p class="text-xs break-all text-danger-500">{{ $error->messages }}</p>
                        </div>
                    @endforeach
                </x-filament::section>
            @endif
            <x-filament::section>
                <x-slot name="heading">Últimas tareas de mantenimiento</x-slot>
                <div class="space-y-2">
                    @forelse($state['runs'] as $run)
                        <div wire:key="odin-maintenance-{{ $run->id }}" class="border-b border-gray-200 pb-2 dark:border-gray-700">
                            <p class="text-sm font-medium">{{ $run->kind }} · {{ $run->status }} · {{ $run->created_at }}</p>
                            @if($run->result)<p class="text-xs break-all text-gray-500">{{ $run->result }}</p>@endif
                        </div>
                    @empty<p>No hay tareas manuales.</p>@endforelse
                </div>
            </x-filament::section>
        </div>
    @endif
</x-filament-panels::page>
