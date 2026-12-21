<x-filament-panels::page>
    @php($state = $this->status())
    @if(!$state['enabled'])
        <x-filament::section>El archivo remoto ODIN está deshabilitado. Actívalo en la configuración del servidor después de verificar la política de lanzamiento.</x-filament::section>
    @else
        <div wire:poll.30s class="sqa-odin-panel">
            <header class="sqa-odin-panel__hero">
                <div>
                    <p class="sqa-odin-panel__eyebrow">ARCHIVO ODIN · SINCRONIZACIÓN</p>
                    <h2>Almacenamiento y sincronización</h2>
                    <p>Salud del dedicado, copias verificadas y configuración de la caché en Linux.</p>
                </div>
                <div class="sqa-odin-panel__hero-actions">
                    <x-filament::button wire:click="synchronize" wire:loading.attr="disabled" icon="heroicon-o-arrow-path">Comprobar grabaciones y mapas</x-filament::button>
                </div>
            </header>
            <div class="sqa-odin-panel__kpis">
                @foreach([
                    [$state['connected'] ? 'Conectado' : 'Sin contacto', 'Recolector Windows', $state['connected'] ? 'success' : 'danger'],
                    [$state['verified'], 'Copias verificadas', 'success'],
                    [$state['remote'], 'Solo en Windows', 'muted'],
                    [$state['requested'], 'Recuperaciones pendientes', 'warning'],
                    [$state['waiting'], 'Por verificar', 'muted'],
                ] as [$value,$label,$tone])
                    <div class="sqa-odin-panel__kpi sqa-odin-panel__kpi--{{ $tone }}">
                        <span class="sqa-odin-panel__kpi-label">{{ $label }}</span>
                        <strong>{{ $value }}</strong>
                    </div>
                @endforeach
            </div>
            <div class="sqa-odin-panel__two-col">
                <section class="sqa-odin-panel__card">
                    <div class="sqa-odin-panel__card-head"><div><h3>Caché histórica</h3><p>Uso local y política de conservación.</p></div><x-filament::icon icon="heroicon-o-circle-stack" class="sqa-odin-panel__header-icon"/></div>
                    <div class="sqa-odin-panel__cache-number"><strong>{{ $state['cache_mib'] }}</strong><span> / {{ $state['settings']->cache_mib }} MiB</span></div>
                    <div class="sqa-odin-panel__progress" role="progressbar" aria-label="Uso de caché" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ min(100, max(0, round(100 * $state['cache_mib'] / max(1, $state['settings']->cache_mib)))) }}"><span style="width:{{ min(100, max(0, round(100 * $state['cache_mib'] / max(1, $state['settings']->cache_mib)))) }}%"></span></div>
                    <p class="sqa-odin-panel__card-copy">Último inventario: <b>{{ $state['settings']->last_sync_at ?? 'Pendiente' }}</b><br>Objetos registrados en Linux: <b>{{ $state['local_mib'] }} MiB</b></p>
                    <span class="sqa-odin-panel__status sqa-odin-panel__status--{{ $state['prune'] ? 'warning' : 'success' }}">Limpieza Linux: {{ $state['prune'] ? 'Habilitada' : 'Solo simulación' }}</span>
                    <p class="sqa-odin-panel__hint">Nunca se eliminan archivos originales del servidor Windows.</p>
                </section>
                <section class="sqa-odin-panel__card">
                    <div class="sqa-odin-panel__card-head"><div><h3>Configuración de caché</h3><p>Límites de almacenamiento y frecuencia.</p></div><x-filament::icon icon="heroicon-o-adjustments-horizontal" class="sqa-odin-panel__header-icon"/></div>
                    <form wire:submit="saveSettings" class="sqa-odin-panel__form">
                        @foreach(['keepRecent'=>['Grabaciones recientes',1,50],'cacheHours'=>['Horas desde último acceso',1,168],'cacheMib'=>['Cuota histórica (MiB)',256,10240],'syncMinutes'=>['Inventario cada (minutos)',1,60]] as $field=>$meta)
                            <label><span>{{ $meta[0] }}</span><x-filament::input.wrapper><x-filament::input type="number" wire:model="{{ $field }}" min="{{ $meta[1] }}" max="{{ $meta[2] }}" /></x-filament::input.wrapper>@error($field)<small class="sqa-odin-panel__error">{{ $message }}</small>@enderror</label>
                        @endforeach
                        <p class="sqa-odin-panel__hint sqa-odin-panel__form-full">Las recuperaciones se rechazan si no hay espacio; las grabaciones activas, copias manuales y publicaciones revisadas quedan protegidas.</p>
                        <div class="sqa-odin-panel__form-full"><x-filament::button type="submit" wire:loading.attr="disabled" icon="heroicon-o-check">Guardar configuración</x-filament::button></div>
                    </form>
                </section>
            </div>
            @if($state['maps'])
                <section class="sqa-odin-panel__card">
                    <div class="sqa-odin-panel__card-head"><div><h3>Cartografía original en Windows</h3><p>Capas y terrenos registrados sin duplicar texturas.</p></div><x-filament::icon icon="heroicon-o-map" class="sqa-odin-panel__header-icon"/></div>
                    <div class="sqa-odin-panel__kpis sqa-odin-panel__kpis--inside">
                        @foreach(['terrains'=>'Terrenos','layers'=>'Texturas originales','cached'=>'Capas en caché Linux','cached_mib'=>'Caché cartográfica (MiB)','pending'=>'Descargas pendientes'] as $key=>$label)
                            <div class="sqa-odin-panel__kpi sqa-odin-panel__kpi--muted"><span class="sqa-odin-panel__kpi-label">{{ $label }}</span><strong>{{ $state['maps'][$key] }}</strong></div>
                        @endforeach
                    </div>
                    <p class="sqa-odin-panel__hint">Terrenos protegidos: {{ implode(', ', $state['maps']['recent_worlds']) ?: 'Ninguno' }} · Limpieza cartográfica: {{ $state['maps']['prune'] ? 'Activada' : 'Desactivada' }}</p>
                    <details class="sqa-odin-panel__details"><summary>Ver inventario de cartografía</summary><div class="sqa-odin-panel__scroll sqa-odin-panel__stack">
                        @forelse($state['maps']['inventory'] as $terrain)
                            <div wire:key="terrain-{{ $terrain->world }}" class="sqa-odin-panel__list-item"><strong>{{ $terrain->world }}</strong><span class="sqa-odin-panel__status sqa-odin-panel__status--{{ $terrain->available ? 'success' : 'warning' }}">{{ $terrain->available ? 'Inventariado' : 'No localizado' }}</span>
                                <p class="sqa-odin-panel__hint">{{ json_decode($terrain->definition, true)['credit'] ?? '' }} · {{ $terrain->seen_at }}</p>
                                @foreach($state['maps']['assets']->get($terrain->world, []) as $layer)
                                    <p class="sqa-odin-panel__card-copy">{{ \App\Services\Odin\OdinMapAssets::LAYERS[$layer->type]['label'] ?? $layer->type }} · {{ round($layer->bytes/1048576, 2) }} MiB · {{ $layer->cached_at ? 'Caché Linux' : ($layer->requested_at ? 'Pendiente' : 'Original Windows') }} @if($layer->error)<span class="sqa-odin-panel__error">{{ $layer->error }}</span>@endif</p>
                                @endforeach
                            </div>
                        @empty<p class="sqa-odin-panel__empty">Todavía no hay inventario cartográfico.</p>@endforelse
                    </div></details>
                </section>
            @endif
            <section class="sqa-odin-panel__card">
                <div class="sqa-odin-panel__card-head"><div><h3>Inventario de sesiones en Windows</h3><p>Estado de importación y recuperación de grabaciones.</p></div><span class="sqa-odin-panel__count">{{ $state['sessions']->count() }} recientes</span></div>
                <div class="sqa-odin-panel__kpis sqa-odin-panel__kpis--inside">
                    @foreach(['imported'=>'Importadas','pending'=>'Pendientes','processing'=>'Procesando','blocked'=>'No autorizadas','error'=>'Errores','missing'=>'No localizadas'] as $key=>$label)
                        <div class="sqa-odin-panel__kpi sqa-odin-panel__kpi--muted"><span class="sqa-odin-panel__kpi-label">{{ $label }}</span><strong>{{ $state['counts'][$key] ?? 0 }}</strong></div>
                    @endforeach
                </div>
                <div class="sqa-odin-panel__recordings">
                    @forelse($state['sessions'] as $session)
                        <div wire:key="session-{{ $session->session_id }}" class="sqa-odin-panel__record">
                            <div class="sqa-odin-panel__record-main"><strong class="sqa-odin-panel__record-title">{{ $session->title }}</strong><p class="sqa-odin-panel__record-date">{{ $session->session_id }} · {{ round($session->bytes/1048576, 2) }} MiB</p><span class="sqa-odin-panel__status sqa-odin-panel__status--{{ $session->status === 'imported' ? 'success' : ($session->status === 'error' ? 'danger' : 'muted') }}">{{ ['imported'=>'Importada','pending'=>'Pendiente','processing'=>'Procesando','blocked'=>'No autorizada','error'=>'Error','missing'=>'No localizada'][$session->status] ?? $session->status }}</span>@if($session->error)<p class="sqa-odin-panel__error">{{ $session->error }}</p>@endif</div>
                            @if($session->status === 'error')<x-filament::button color="gray" size="sm" wire:click="retrySession('{{ $session->session_id }}')" wire:loading.attr="disabled">Reintentar</x-filament::button>@endif
                        </div>
                    @empty<p class="sqa-odin-panel__empty">El dedicado aún no ha enviado el inventario.</p>@endforelse
                </div>
            </section>
            @if(count($state['errors']))
                <section class="sqa-odin-panel__card">
                    <div class="sqa-odin-panel__card-head"><div><h3>Incidencias de copias</h3><p>Errores de verificación y recuperación.</p></div></div>
                    <div class="sqa-odin-panel__stack">
                        @foreach($state['errors'] as $object)
                            <div wire:key="object-{{ $object->id }}" class="sqa-odin-panel__record"><div class="sqa-odin-panel__record-main"><strong>{{ $object->kind }}</strong><p class="sqa-odin-panel__record-date">{{ $object->id }}</p><p class="sqa-odin-panel__error">{{ $object->error }}</p></div><x-filament::button color="gray" size="sm" wire:click="retryObject('{{ $object->id }}')" wire:loading.attr="disabled">Reintentar</x-filament::button></div>
                        @endforeach
                    </div>
                </section>
            @endif
        </div>
    @endif
</x-filament-panels::page>
