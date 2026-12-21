<x-filament-panels::page>
    @php
        $state = $this->overview();
    @endphp
    @if(!$state['ready'])
        <x-filament::section>Ejecuta las migraciones de ODIN para habilitar este panel.</x-filament::section>
    @else
        <div wire:poll.30s class="sqa-odin-panel">
            <header class="sqa-odin-panel__hero">
                <div>
                    <p class="sqa-odin-panel__eyebrow">CENTRO DE CONTROL · ODIN</p>
                    <h2>Grabaciones, GLOBAL y estadísticas</h2>
                    <p>Comprueba las revisiones, identifica incidencias y gestiona los recálculos desde un único lugar.</p>
                </div>
                <div class="sqa-odin-panel__hero-actions">
                    <x-filament::button wire:click="verifyGlobal" wire:loading.attr="disabled" icon="heroicon-o-shield-check">Verificar GLOBAL</x-filament::button>
                    <x-filament::button color="gray" wire:click="updateStatistics" wire:loading.attr="disabled" icon="heroicon-o-arrow-path">Actualizar estadísticas</x-filament::button>
                </div>
            </header>

            <div class="sqa-odin-panel__kpis" aria-label="Resumen GLOBAL">
                @foreach([
                    ['correcto','Correctas','heroicon-o-check-circle','success'],
                    ['reintento_encolado','En recuperación','heroicon-o-arrow-path','warning'],
                    ['sin_global_origen','Sin GLOBAL en origen','heroicon-o-archive-box','muted'],
                    ['requiere_revision','Revisión manual','heroicon-o-exclamation-triangle','warning'],
                    ['error_comprobacion','Errores','heroicon-o-x-circle','danger'],
                ] as [$key,$label,$icon,$tone])
                    <article class="sqa-odin-panel__kpi sqa-odin-panel__kpi--{{ $tone }}">
                        <div class="sqa-odin-panel__kpi-label"><x-filament::icon :icon="$icon" class="sqa-odin-panel__kpi-icon"/> {{ $label }}</div>
                        <strong>{{ $state['counts'][$key] ?? 0 }}</strong>
                    </article>
                @endforeach
            </div>

            <div class="sqa-odin-panel__two-col">
                <section class="sqa-odin-panel__card">
                    <div class="sqa-odin-panel__card-head"><div><h3>Integridad GLOBAL</h3><p>Comprobación de contenido original frente a lo publicado.</p></div><x-filament::icon icon="heroicon-o-shield-check" class="sqa-odin-panel__header-icon"/></div>
                    <p class="sqa-odin-panel__card-copy">Solo se recuperan automáticamente registros autenticados cuando la revisión táctica anterior se conserva intacta. Un RPT sin GLOBAL de origen requiere recuperar su archivo original.</p>
                    <span class="sqa-odin-panel__hint">Las verificaciones periódicas se realizan en segundo plano.</span>
                </section>
                <section class="sqa-odin-panel__card">
                    <div class="sqa-odin-panel__card-head"><div><h3>Estadísticas calculadas</h3><p>Resultados guardados y asociados a revisiones ODIN.</p></div><x-filament::icon icon="heroicon-o-chart-bar" class="sqa-odin-panel__header-icon"/></div>
                    <div class="sqa-odin-panel__mini-stats">
                        <div><strong>{{ $state['stat_sessions'] }}</strong><span>Grabaciones</span></div>
                        <div><strong>{{ $state['stat_players'] }}</strong><span>Registros de jugadores</span></div>
                    </div>
                    <span class="sqa-odin-panel__hint">La actualización general procesa hasta 3 revisiones sin restaurar archivos históricos y recalcula insignias.</span>
                </section>
            </div>

            <section class="sqa-odin-panel__card">
                <div class="sqa-odin-panel__card-head"><div><h3>Grabaciones recientes</h3><p>Estado de cada revisión, GLOBAL y estadísticas; recálculo individual cuando sea necesario.</p></div><span class="sqa-odin-panel__count">{{ $state['rows']->count() }} recientes</span></div>
                <div class="sqa-odin-panel__recordings">
                    @forelse($state['rows'] as $r)
                        @php
                            $statsOK = $r->stat_revision === $r->revision_id && (int)$r->stat_algorithm === $state['statistics_version'];
                            $globalOK = $r->global_status === 'correcto';
                            $problem = in_array($r->global_status, ['requiere_revision', 'error_comprobacion'], true);
                        @endphp
                        <article wire:key="odin-record-{{ $r->recording_id }}" class="sqa-odin-panel__record">
                            <div class="sqa-odin-panel__record-main">
                                <strong class="sqa-odin-panel__record-title">{{ $r->title }}</strong>
                                <p class="sqa-odin-panel__record-date">{{ $r->started_at }} · Evento #{{ $r->operation_id ?? 'No vinculado' }}</p>
                                <div class="sqa-odin-panel__badges">
                                    <span class="sqa-odin-panel__status sqa-odin-panel__status--{{ $globalOK ? 'success' : ($problem ? 'danger' : 'muted') }}">GLOBAL: {{ match ($r->global_status) {'correcto' => 'Correcto', 'reintento_encolado' => 'Reintentando', 'sin_global_origen' => 'Sin origen', 'requiere_revision' => 'Revisión manual', 'error_comprobacion' => 'Error', default => 'Sin comprobar'} }}</span>
                                    <span class="sqa-odin-panel__status sqa-odin-panel__status--{{ $statsOK ? 'success' : 'warning' }}">Estadísticas: {{ $statsOK ? 'Actualizadas' : 'Pendientes' }}</span>
                                    <span class="sqa-odin-panel__status sqa-odin-panel__status--muted">Revisión {{ $r->revision_status }}</span>
                                </div>
                                <p class="sqa-odin-panel__record-counts">GLOBAL original <b>{{ $r->source_global ?? '—' }}</b> · Publicado <b>{{ $r->published_global ?? '—' }}</b> · Reintentos <b>{{ $r->attempts ?? 0 }}</b></p>
                                @if($r->detail)<p class="sqa-odin-panel__error">{{ $r->detail }}</p>@endif
                            </div>
                            <div class="sqa-odin-panel__record-action">
                                <x-filament::button color="gray" size="sm" wire:click="updateRecording('{{ $r->recording_id }}')" wire:loading.attr="disabled" icon="heroicon-o-arrow-path">Recalcular</x-filament::button>
                            </div>
                        </article>
                    @empty
                        <p class="sqa-odin-panel__empty">Todavía no hay grabaciones publicadas.</p>
                    @endforelse
                </div>
            </section>

            <div class="sqa-odin-panel__two-col">
                <section class="sqa-odin-panel__card">
                    <div class="sqa-odin-panel__card-head"><div><h3>Últimas tareas</h3><p>Estado de acciones manuales y resultados.</p></div></div>
                    <div class="sqa-odin-panel__stack">
                        @forelse($state['runs'] as $run)
                            <div wire:key="odin-maintenance-{{ $run->id }}" class="sqa-odin-panel__list-item">
                                <div class="sqa-odin-panel__list-title"><strong>{{ $run->kind }}</strong><span class="sqa-odin-panel__status sqa-odin-panel__status--{{ $run->status === 'completado' ? 'success' : ($run->status === 'error' ? 'danger' : 'muted') }}">{{ $run->status }}</span></div>
                                <small>{{ $run->created_at }}</small>
                                @if($run->result)<p class="sqa-odin-panel__result">{{ $run->result }}</p>@endif
                            </div>
                        @empty
                            <p class="sqa-odin-panel__empty">Todavía no se han solicitado tareas manuales.</p>
                        @endforelse
                    </div>
                </section>
                <section class="sqa-odin-panel__card">
                    <div class="sqa-odin-panel__card-head"><div><h3>Importaciones con error</h3><p>Los archivos privados originales se conservan.</p></div><span class="sqa-odin-panel__count">{{ $state['import_errors']->count() }}</span></div>
                    <div class="sqa-odin-panel__stack">
                        @forelse($state['import_errors'] as $error)
                            <div class="sqa-odin-panel__list-item">
                                <strong>{{ $error->created_at }}</strong>
                                <small class="sqa-odin-panel__result">{{ $error->id }}</small>
                                <p class="sqa-odin-panel__error">{{ $error->messages }}</p>
                            </div>
                        @empty
                            <p class="sqa-odin-panel__empty">No hay importaciones recientes en error.</p>
                        @endforelse
                    </div>
                </section>
            </div>
        </div>
    @endif
</x-filament-panels::page>
