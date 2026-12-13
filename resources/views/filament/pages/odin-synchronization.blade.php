<x-filament-panels::page>
    @php($state = $this->status())
    @if(!$state['enabled'])
        <x-filament::section><p>El archivo remoto ODIN está deshabilitado. Actívalo en la configuración del servidor después de verificar la política de lanzamiento.</p></x-filament::section>
    @else
        <div wire:poll.15s class="space-y-6">
            <x-filament::section>
                <x-slot name="heading">Estado del dedicado</x-slot>
                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div><p class="text-sm text-gray-500">Recolector de archivo</p><p class="font-semibold">{{ $state['connected'] ? 'Conectado' : 'Sin contacto reciente' }}</p></div>
                    <div><p class="text-sm text-gray-500">Último inventario completo</p><p>{{ $state['settings']->last_sync_at ?? 'Pendiente' }}</p></div>
                    <div><p class="text-sm text-gray-500">Caché histórica</p><p>{{ $state['cache_mib'] }} / {{ $state['settings']->cache_mib }} MiB</p></div>
                    <div><p class="text-sm text-gray-500">Limpieza Linux</p><p>{{ $state['prune'] ? 'Habilitada' : 'Deshabilitada (solo simulación)' }}</p></div>
                    <div><p class="text-sm text-gray-500">Copias verificadas</p><p class="text-xl font-semibold">{{ $state['verified'] }}</p></div>
                    <div><p class="text-sm text-gray-500">Objetos solo en Windows</p><p class="text-xl font-semibold">{{ $state['remote'] }}</p></div>
                    <div><p class="text-sm text-gray-500">Recuperaciones pendientes</p><p class="text-xl font-semibold">{{ $state['requested'] }}</p></div>
                    <div><p class="text-sm text-gray-500">Copias por verificar</p><p class="text-xl font-semibold">{{ $state['waiting'] }}</p></div>
                </div>
                <div class="mt-4 flex flex-wrap gap-3"><x-filament::button wire:click="synchronize" wire:loading.attr="disabled">Comprobar grabaciones y cartografía del dedicado</x-filament::button><p class="text-sm text-gray-500 self-center">{{ $state['local_mib'] }} MiB de objetos registrados en Linux. Nunca se borran originales de Windows.</p></div>
            </x-filament::section>
            <x-filament::section>
                <x-slot name="heading">Configuración de caché</x-slot>
                <form wire:submit="saveSettings" class="space-y-4">
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        @foreach(['keepRecent'=>['Grabaciones recientes',1,50],'cacheHours'=>['Horas desde el último acceso',1,168],'cacheMib'=>['Cuota histórica (MiB)',256,10240],'syncMinutes'=>['Intervalo de inventario (minutos)',1,60]] as $field=>$meta)
                            <label class="block"><span class="text-sm font-medium">{{ $meta[0] }}</span><x-filament::input.wrapper><x-filament::input type="number" wire:model="{{ $field }}" min="{{ $meta[1] }}" max="{{ $meta[2] }}" /></x-filament::input.wrapper>@error($field)<span class="text-sm text-danger-500">{{ $message }}</span>@enderror</label>
                        @endforeach
                    </div>
                    <p class="text-sm text-gray-500">Las copias históricas conservan 24 horas por defecto. Se rechazan nuevas recuperaciones cuando falta espacio; no se eliminan archivos activos para forzar una descarga. Las copias manuales y publicaciones revisadas quedan protegidas.</p>
                    <x-filament::button type="submit">Guardar configuración</x-filament::button>
                </form>
            </x-filament::section>
            @if($state['maps'])
                <x-filament::section>
                    <x-slot name="heading">Cartografía original en Windows</x-slot>
                    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                        @foreach(['terrains'=>'Terrenos','layers'=>'Texturas originales','cached'=>'Capas en caché Linux','cached_mib'=>'Caché cartográfica (MiB)','pending'=>'Descargas pendientes'] as $key=>$label)
                            <div><p class="text-sm text-gray-500">{{ $label }}</p><p class="text-xl font-semibold">{{ $state['maps'][$key] }}</p></div>
                        @endforeach
                        <div><p class="text-sm text-gray-500">Limpieza de mapas</p><p>{{ $state['maps']['prune'] ? 'Activada' : 'Desactivada' }}</p></div>
                    </div>
                    <p class="mt-3 text-sm text-gray-500">Terrenos protegidos por las últimas grabaciones: {{ implode(', ', $state['maps']['recent_worlds']) ?: 'Ninguno' }}. Las texturas se comparten por identificador de terreno. Las copias anteriores y la cartografía personalizada están protegidas.</p>
                    <div class="mt-3 max-h-96 overflow-auto space-y-3">
                        @forelse($state['maps']['inventory'] as $terrain)
                            <div wire:key="terrain-{{ $terrain->world }}" class="border-b border-gray-200 pb-2 dark:border-gray-700">
                                <p class="font-medium">{{ $terrain->world }} · {{ $terrain->available ? 'Inventariado' : 'No localizado' }}</p>
                                <p class="text-xs text-gray-500">{{ json_decode($terrain->definition,true)['credit'] ?? '' }} · {{ $terrain->seen_at }}</p>
                                @foreach($state['maps']['assets']->get($terrain->world,[]) as $layer)
                                    <p class="text-sm break-words">{{ \App\Services\Odin\OdinMapAssets::LAYERS[$layer->type]['label'] ?? $layer->type }} · {{ round($layer->bytes/1048576,2) }} MiB · {{ $layer->cached_at ? 'Caché Linux' : ($layer->requested_at ? 'Pendiente' : 'Original Windows / posible copia local') }} @if($layer->error)<span class="text-danger-500">{{ $layer->error }}</span>@endif</p>
                                @endforeach
                            </div>
                        @empty<p>Todavía no se ha recibido un inventario de mapas.</p>@endforelse
                    </div>
                </x-filament::section>
            @endif
            <x-filament::section>
                <x-slot name="heading">Inventario de sesiones en Windows</x-slot>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6">
                    @foreach(['imported'=>'Importadas','pending'=>'Pendientes','processing'=>'Procesando','blocked'=>'No autorizadas','error'=>'Errores','missing'=>'No localizadas'] as $key=>$label)
                        <div><p class="text-sm text-gray-500">{{ $label }}</p><p class="text-xl font-semibold">{{ $state['counts'][$key] ?? 0 }}</p></div>
                    @endforeach
                </div>
                <div class="mt-4 space-y-3">
                    @forelse($state['sessions'] as $session)
                        <div wire:key="session-{{ $session->session_id }}" class="border-b border-gray-200 pb-3 dark:border-gray-700 flex flex-wrap justify-between gap-2">
                            <div class="min-w-0"><p class="font-medium break-words">{{ $session->title }}</p><p class="text-xs text-gray-500 break-all">{{ $session->session_id }} · {{ round($session->bytes/1048576,2) }} MiB · {{ ['imported'=>'Importada','pending'=>'Pendiente','processing'=>'Procesando','blocked'=>'No autorizada','error'=>'Error','missing'=>'No localizada'][$session->status] ?? $session->status }}</p>@if($session->error)<p class="text-sm text-danger-500 break-words">{{ $session->error }}</p>@endif</div>
                            @if($session->status==='error')<x-filament::button color="gray" size="sm" wire:click="retrySession('{{ $session->session_id }}')">Reintentar</x-filament::button>@endif
                        </div>
                    @empty<p>El dedicado todavía no ha enviado el inventario.</p>@endforelse
                </div>
            </x-filament::section>
            @if(count($state['errors']))
                <x-filament::section><x-slot name="heading">Errores de copias y recuperaciones</x-slot>
                    @foreach($state['errors'] as $object)<div wire:key="object-{{ $object->id }}" class="py-2 border-b border-gray-200 dark:border-gray-700 flex flex-wrap justify-between gap-2"><div class="min-w-0"><p class="text-sm break-all">{{ $object->kind }} · {{ $object->id }}</p><p class="text-sm text-danger-500">{{ $object->error }}</p></div><x-filament::button color="gray" size="sm" wire:click="retryObject('{{ $object->id }}')">Reintentar</x-filament::button></div>@endforeach
                </x-filament::section>
            @endif
        </div>
    @endif
</x-filament-panels::page>
