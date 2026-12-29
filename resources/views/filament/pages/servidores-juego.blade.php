<x-filament-panels::page>
    @if ($configuraciones)
        @include('filament.pages.servidores-juego-configuraciones')
    @else
    <div class="sqa-server-panel" x-data="sqaMissionControl(@js($this->canViewServerLogs()))" x-cloak wire:ignore.self>
        <nav class="sqa-server-panel__navigation" aria-label="Secciones de Mission Control" wire:ignore>
            <button type="button" :class="{'is-active':activeView === 'servers'}" @click="closeLogs()">Servidores</button>
            @if ($this->canViewServerLogs())
            <button type="button" x-show="canViewLogs" :class="{'is-active':activeView === 'logs'}" @click="openLogs(logServer || 'operativos')">Logs</button>
            @endif
        </nav>
        <div class="sqa-server-panel__intro" wire:ignore>
            <div>
                <h1>Servidores de juego</h1>
                <p>Estado en directo · se actualiza cada 5 s <span x-show="checkedAt">· última lectura <span x-text="checkedAt"></span></span></p>
            </div>
            <div class="sqa-server-panel__intro-indicators">
                <a class="sqa-server-panel__config-link" href="{{ url('/admin/servidores-juego?configuraciones=1') }}">Configuraciones</a>
                @if ($this->canConfigureServers())
                    <button type="button" class="sqa-server-panel__config-link" wire:click="checkOdinNow" wire:loading.attr="disabled" wire:target="checkOdinNow">Comprobar ODIN ahora</button>
                @endif
                <span class="sqa-server-panel__mode" x-show="mode" x-text="'Modo: ' + modeLabel()"></span>
                <span class="sqa-server-panel__preview" :class="connected ? 'sqa-server-panel__preview--on' : 'sqa-server-panel__preview--off'">
                    <span class="sqa-server-panel__preview-dot"></span>
                    <span x-text="!ready ? 'Conectando…' : (connected ? (readOnly ? 'Solo lectura' : 'Conectado') : 'Sin conexión')"></span>
                </span>
            </div>
        </div>

        <div class="sqa-server-panel__banners" aria-live="polite" wire:ignore>
            <div class="sqa-server-panel__banner sqa-server-panel__banner--error" x-show="ready && !connected">
                <strong>Sin conexión con Mission Control</strong>
                <span x-text="(error || 'No se ha podido obtener el estado.') + ' Se reintentará cada 5 segundos. Los datos pueden estar desactualizados. ' + lastReading() + '.'"></span>
            </div>
            <div class="sqa-server-panel__banner sqa-server-panel__banner--warning" x-show="connected && readOnly">
                <strong>Mission Control está en modo solo lectura</strong><span>Los controles están desactivados.</span>
            </div>
            <div class="sqa-server-panel__banner sqa-server-panel__banner--warning" x-show="connected && catalogError">
                <strong>No se pudo actualizar la lista de eventos</strong><span x-text="catalogError"></span>
            </div>
        </div>
        <div class="sqa-server-panel__layout" x-show="activeView === 'servers'" :class="{'sqa-server-panel__layout--stale':stale}" wire:ignore.self>
            {{-- Columna de academias --}}
            <section class="sqa-server-panel__academies" aria-labelledby="sqa-academies-title" wire:ignore>
                <div class="sqa-server-panel__section-title">
                    <h2 id="sqa-academies-title">Academias</h2>
                    <span>Servidores de entrenamiento</span>
                </div>
                <div class="sqa-server-panel__academy-list">
                    <template x-for="academy in academies" :key="academy.id">
                        <article class="sqa-server-panel__card sqa-server-panel__academy-card">
                            <div class="sqa-server-panel__card-head">
                                <div>
                                    <h3 x-text="academy.name"></h3>
                                    <p><span x-show="academy.mission" x-text="academy.mission + ' · '"></span>puerto <span x-text="academy.port"></span></p>
                                </div>
                                <span class="sqa-server-panel__status" :class="statusClass(academy.state)">
                                    <i></i><span x-text="statusLabel(academy.state)"></span>
                                </span>
                            </div>

                            <div class="sqa-server-panel__mini-grid">
                                <div class="sqa-server-panel__mini-stat"><span>En marcha</span><strong x-text="onlineUptime(academy)"></strong></div>
                                <div class="sqa-server-panel__mini-stat"><span>Jugadores</span><strong x-text="playerLine(academy)"></strong></div>
                            </div>

                            <p class="sqa-server-panel__server-error" x-show="academy.lastError" x-text="'Último error: ' + academy.lastError"></p>
                            <div x-show="!academy.controlable" class="sqa-server-panel__external-note">Este servidor no se controla desde Mission Control.</div>
                            <div class="sqa-server-panel__button-grid" x-show="academy.controlable">
                                <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--start" :disabled="!allowAction(academy,'arrancar')" @click="command('academia', academy.id, 'arrancar')" x-text="isBusy(academy.id) ? 'Enviando…' : 'Arrancar'"></button>
                                <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--stop" :disabled="!allowAction(academy,'parar')" @click="command('academia', academy.id, 'parar')" x-text="isBusy(academy.id) ? 'Enviando…' : 'Parar'"></button>
                                <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--neutral" :disabled="!allowAction(academy,'reiniciar')" @click="command('academia', academy.id, 'reiniciar')" x-text="isBusy(academy.id) ? 'Enviando…' : 'Reiniciar'"></button>
                            </div>


                            @if ($this->canViewServerLogs())
                                <div class="sqa-server-panel__logs-action" x-show="canViewLogs">
                                    <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--neutral" @click="openLogs(academy.id)">Logs</button>
                                </div>
                            @endif

                            <template x-if="academy.hasDaily">
                                <div>
                                    <div class="sqa-server-panel__restart">
                                        <label class="sqa-server-panel__check-label"><input type="checkbox" x-model="academy.auto" :disabled="!allowRestartConfig(academy)" @change="saveRestart(academy)"/><span>Reinicio automático diario</span></label>
                                        <label class="sqa-server-panel__time-label">a las <input type="time" x-model="academy.time" :disabled="!allowRestartConfig(academy)" @change="saveRestart(academy)" /></label>
                                    </div>
                                    <p class="sqa-server-panel__next" x-text="restartLine(academy)"></p>
                                </div>
                            </template>
                        </article>
                    </template>
                </div>
            </section>

            {{-- Columna principal de operativos --}}
            <section class="sqa-server-panel__operations" aria-labelledby="sqa-operations-title">
                <div class="sqa-server-panel__section-title">
                    <h2 id="sqa-operations-title">Partida</h2>
                    <span>Una sola partida a la vez · Arma 3 Operativos · puerto 2302</span>

                </div>
                <article class="sqa-server-panel__card sqa-server-panel__operations-card" wire:ignore>
                    <div class="sqa-server-panel__operations-status">
                        <div class="sqa-server-panel__card-head">
                            <span class="sqa-server-panel__status" :class="statusClass(operation.state)"><i></i><span x-text="statusLabel(operation.state)"></span></span>
                            <span class="sqa-server-panel__subtle" x-text="sinceLabel(operation)"></span>
                        </div>
                        <div class="sqa-server-panel__uptime">
                            <span>Tiempo en marcha</span>
                            <strong x-text="onlineUptime(operation)"></strong>
                        </div>
                        <div class="sqa-server-panel__mini-grid">
                            <div class="sqa-server-panel__mini-stat"><span>Jugadores</span><strong x-text="playerLine(operation)"></strong></div>
                            <div class="sqa-server-panel__mini-stat"><span>Headless clients</span><strong x-text="hcLine(operation)"></strong></div>
                        </div>
                        <div class="sqa-server-panel__current-mission">
                            <span>Misión cargada</span>
                            <strong x-text="operation.state === 'detenido' ? 'Ninguna' : (operation.mission || 'Ninguna')"></strong>
                            <small x-text="operation.pbo || (operation.state === 'detenido' ? 'Elige una misión y pulsa Lanzar.' : '')"></small>
                            <small x-show="operation.launchedBy && operation.state !== 'detenido'" x-text="'Lanzado por ' + operation.launchedBy"></small>
                        </div>
                        <p class="sqa-server-panel__server-error" x-show="operation.lastError" x-text="'Último error: ' + operation.lastError"></p>
                        <div class="sqa-server-panel__external-note" x-show="!operation.controlable || operation.state === 'externo'">Servidor iniciado fuera de Mission Control. No se puede controlar desde aquí.</div>
                        <div class="sqa-server-panel__operations-buttons" x-show="operation.controlable && operation.state !== 'externo'">
                            <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--stop" :disabled="!allowAction(operation,'parar')" @click="command('operativos', 'operativos', 'parar')" x-text="isBusy('operativos') ? 'Enviando…' : 'Parar'"></button>
                            <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--neutral" :disabled="!allowAction(operation,'reiniciar')" @click="command('operativos', 'operativos', 'reiniciar')" x-text="isBusy('operativos') ? 'Enviando…' : 'Reiniciar'"></button>
                        </div>
                        @if ($this->canViewServerLogs())
                            <div class="sqa-server-panel__logs-action" x-show="canViewLogs">
                                <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--neutral" @click="openLogs('operativos')">Logs · servidor y HC</button>
                            </div>
                        @endif
                        @if (config('odin.automatic_policy_enabled') && config('odin.require_web_policy') && (auth()->user()?->hasRole('admin') || auth()->user()?->can('game-servers.launch')))
                            <details class="sqa-server-panel__hint-box" x-show="connected && canLaunch && operation.state === 'en_marcha'">
                                <summary>Recuperar ODIN en caliente</summary>
                                <p>Si ODIN no se inicializó, copia este código en la consola de depuración de Arma 3 y ejecútalo como administrador con <strong>SERVER EXEC</strong>. No uses LOCAL ni GLOBAL EXEC. No reinicia la misión ni inicia una segunda grabación. Respeta la autorización de Laravel.</p>
                                <textarea x-ref="odinRecoveryCode" readonly rows="7" aria-label="Código de recuperación ODIN" style="width:100%;font-family:monospace;font-size:12px;resize:vertical;">{{ file_get_contents(base_path('ops/odin/mission-control/Recuperar-ODIN.sqf')) }}</textarea>
                                <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--neutral" @click="navigator.clipboard.writeText($refs.odinRecoveryCode.value).then(() => notice('Código copiado. Ejecuta SERVER EXEC en Arma 3.','ok')).catch(() => { $refs.odinRecoveryCode.select(); notice('Copia el código seleccionado manualmente.'); })">Copiar código de recuperación</button>
                                <small>El resultado se escribe únicamente en el RPT del servidor. Si el addon no está cargado o el grabador ya se inicializó, no se puede recuperar por esta vía.</small>
                            </details>
                        @endif
                    </div>

                    <div class="sqa-server-panel__launch">
                        <div class="sqa-server-panel__field-label" id="sqa-demo-activity-label">
                            <span>Misión de la web</span>
                            <button type="button" class="sqa-server-panel__reload" :disabled="loading" @click="reloadActivities()">Recargar</button>
                        </div>
                        <div class="sqa-server-panel__picker" @click.outside="closeActivityPicker()" @keydown.escape.window="closeActivityPicker(true)">
                            <button
                                type="button"
                                class="sqa-server-panel__picker-trigger"
                                id="sqa-demo-activity"
                                x-ref="activityPickerTrigger"
                                aria-haspopup="listbox"
                                aria-controls="sqa-demo-activity-options"
                                aria-labelledby="sqa-demo-activity-label"
                                :aria-expanded="activityPickerOpen ? 'true' : 'false'"
                                :disabled="!canPick()"
                                @click="toggleActivityPicker()"
                            >
                                <span class="sqa-server-panel__picker-current" x-text="selectedId ? ((displayActivity.whenLabel ? displayActivity.whenLabel + ' · ' : '') + displayActivity.name) : '— Elige una misión —'"></span>
                                <svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                            </button>

                            <div class="sqa-server-panel__picker-popup" x-show="activityPickerOpen" x-transition.opacity.duration.120ms style="display:none">
                                <div class="sqa-server-panel__picker-search">
                                    <svg aria-hidden="true" viewBox="0 0 24 24" width="17" height="17" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><circle cx="11" cy="11" r="7"/><path d="m16 16 5 5"/></svg>
                                    <input
                                        x-ref="activitySearchInput"
                                        type="search"
                                        x-model="activitySearch"
                                        autocomplete="off"
                                        spellcheck="false"
                                        placeholder="Buscar por evento, actividad o PBO..."
                                        aria-label="Buscar misiones"
                                        @keydown.arrow-down.prevent="moveActivitySelection(1)"
                                        @keydown.arrow-up.prevent="moveActivitySelection(-1)"
                                        @keydown.enter.prevent="chooseActiveActivity()"
                                    />
                                    <button type="button" x-show="activitySearch.length > 0" @click="activitySearch = ''; activeActivityIndex = 0; $refs.activitySearchInput.focus()" aria-label="Limpiar búsqueda" class="sqa-server-panel__picker-clear">×</button>
                                </div>
                                <div class="sqa-server-panel__picker-summary" x-text="activityCountLabel" aria-live="polite"></div>
                                <div class="sqa-server-panel__picker-list" id="sqa-demo-activity-options" role="listbox" aria-label="Misiones disponibles">
                                    <div class="sqa-server-panel__picker-empty" x-show="filteredActivities.length === 0" x-text="activitySearch ? 'No hay eventos que coincidan con la búsqueda.' : 'No hay eventos disponibles.'"></div>
                                    <template x-for="group in filteredActivityGroups" :key="group.id">
                                        <div class="sqa-server-panel__picker-group" role="group" :aria-label="group.title">
                                            <div class="sqa-server-panel__picker-group-heading" x-text="group.title"></div>
                                            <template x-for="activity in group.items" :key="activity.id">
                                                <button
                                                    type="button"
                                                    role="option"
                                                    :id="'sqa-mission-option-' + activity.id.replace(/[^a-z0-9_-]/gi, '-')"
                                                    tabindex="-1"
                                                    class="sqa-server-panel__picker-option"
                                                    :class="{ 'sqa-server-panel__picker-option--active': activityIndex(activity.id) === activeActivityIndex, 'sqa-server-panel__picker-option--selected': selectedId === activity.id }"
                                                    :aria-selected="selectedId === activity.id ? 'true' : 'false'"
                                                    @mouseenter="activeActivityIndex = activityIndex(activity.id)"
                                                    @click="chooseActivity(activity)"
                                                >
                                                    <span class="sqa-server-panel__picker-option-content">
                                                        <span class="sqa-server-panel__picker-option-name" x-text="activity.whenLabel && !['folder','campaign'].includes(activity.group) ? activity.whenLabel + ' · ' + activity.name : activity.name"></span>
                                                        <small x-show="!!activity.reason" x-text="activity.reason"></small><small x-show="activity.group === 'folder' && !activity.reason && !activity.activityName">Sin actividad enlazada</small><small x-show="activity.group === 'folder' && !!activity.activityName" x-text="'Actividad vinculada · ' + activity.pbo"></small>
                                                    </span>
                                                    <span class="sqa-server-panel__picker-option-status" :class="'sqa-server-panel__picker-option-status--' + syncTone(activity.sync)" :title="syncLabel(activity.sync)">
                                                        <i></i><span x-text="missionBadge(activity)"></span>
                                                    </span>
                                                </button>
                                            </template>
                                        </div>
                                    </template>
                                </div>
                                <div class="sqa-server-panel__picker-legend">
                                    <span><i class="sqa-server-panel__legend-dot sqa-server-panel__legend-dot--ok"></i> Lista para lanzar</span>
                                    <span><i class="sqa-server-panel__legend-dot sqa-server-panel__legend-dot--warning"></i> Falta algo</span>
                                    <span><i class="sqa-server-panel__legend-dot sqa-server-panel__legend-dot--danger"></i> Sin PBO</span>
                                </div>
                            </div>
                        </div>
                        <p class="sqa-server-panel__locked" x-show="!!lockReason()" x-text="lockReason()"></p>
                        <div class="sqa-server-panel__activity-details" x-show="hasSelected" x-cloak>
                            <div class="sqa-server-panel__activity-head">
                                <h3 x-text="displayActivity.name"></h3>
                            </div>
                            <div class="sqa-server-panel__activity-meta">
                                <span x-text="displayActivity.event"></span>
                                <span x-show="displayActivity.type" x-text="displayActivity.type"></span><span x-show="displayActivity.multiclan">Multiclan</span><a x-show="displayActivity.activityLink" :href="displayActivity.activityLink" target="_blank" rel="noopener noreferrer">Editar actividad en Filament</a>
                                
                                
                                <a x-show="displayActivity.webLink" :href="displayActivity.webLink" target="_blank" rel="noopener noreferrer">Ver en la web</a>
                            </div>

                            <p x-show="displayActivity.configurationSource" class="sqa-server-panel__profile-info">
                                <strong>Configuración de campaña:</strong> <span x-text="displayActivity.configurationSource"></span>
                            </p>
                            <p x-show="displayActivity.configurationSource && displayActivity.linkedEventId" class="sqa-server-panel__profile-info">
                                Próximo evento: <a :href="'/eventos/' + displayActivity.linkedEventId" x-text="displayActivity.linkedEventName" target="_blank" rel="noopener noreferrer"></a>
                                <span x-text="displayActivity.linkedEventStatus"></span>
                            </p>
                            <p class="sqa-server-panel__mission-warning" x-show="displayActivity.reason" x-text="displayActivity.reason"></p>
                            <p class="sqa-server-panel__campaign-progress" x-show="!!displayActivity.saveInfo" x-text="displayActivity.saveInfo"></p>
                            <p class="sqa-server-panel__profile-info" x-show="displayActivity.mode !== 'Campaña'" x-text="'Perfil del servidor: '+(displayActivity.profile === 'multiclanes' ? 'multiclanes' : 'estándar (martes, viernes…)')"></p>

                            <div class="sqa-server-panel__activity-checks">
                                <div class="sqa-server-panel__check">
                                    <span class="sqa-server-panel__signal" :class="'sqa-server-panel__signal--' + (displayActivity.pboReady ? 'ok' : 'danger')" x-text="displayActivity.pboReady ? '✓' : '×'"></span>
                                    <div>
                                        <strong x-text="displayActivity.pboReady ? '.pbo en la carpeta de misiones' : (displayActivity.pbo ? 'El .pbo no está en la carpeta de misiones' : 'La actividad no tiene .pbo en la web')"></strong>
                                        <small x-text="displayActivity.pbo || 'Falta el archivo PBO'"></small>
                                    </div>
                                </div>
                                <div class="sqa-server-panel__check" :class="{'sqa-server-panel__check--missing':missingAddons.length > 0}">
                                    <span class="sqa-server-panel__signal" :class="'sqa-server-panel__signal--' + (missingAddons.length ? 'danger' : (addonsAvailable && !displayActivity.addonsFromActivity ? 'ok' : 'neutral'))" x-text="missingAddons.length ? '×' : (addonsAvailable ? '✓' : '·')"></span>
                                    <div>
                                        <strong x-text="addonStatusText"></strong>
                                        <small x-text="addonStatusDescription"></small>
                                    </div>
                                </div>
                                <div class="sqa-server-panel__check" x-show="serverMods.length > 0">
                                    <span class="sqa-server-panel__signal sqa-server-panel__signal--neutral">·</span>
                                    <div>
                                        <strong x-text="serverMods.length + ' server mods'"></strong>
                                        <small x-text="serverMods.join(', ')"></small>
                                    </div>
                                </div>
                            </div>

                            <div class="sqa-server-panel__addons" x-show="addonNames.length > 0">
                                <button type="button" class="sqa-server-panel__addons-toggle" :aria-expanded="showAddons ? 'true' : 'false'" @click="showAddons = !showAddons">
                                    <span x-text="showAddons ? '▾' : '▸'"></span>
                                    <span x-text="'Ver los ' + addonNames.length + ' addons'"></span>
                                </button>
                                <div class="sqa-server-panel__addons-list" x-show="showAddons" x-transition.opacity.duration.120ms>
                                    <template x-for="name in addonNames" :key="name">
                                        <div class="sqa-server-panel__addon-row" :class="{'sqa-server-panel__addon-row--missing':missingAddons.includes(name)}">
                                            <span x-text="name"></span>
                                            <span x-text="missingAddons.includes(name) ? 'Falta' : (displayActivity.addonsFromActivity ? 'Sin verificar' : 'Instalado')"></span>
                                        </div>
                                    </template>
                                </div>
                            </div>
                            
                        </div>
                        <p class="sqa-server-panel__locked" x-show="!hasSelected">Elige una misión para ver qué se va a lanzar.</p>
                        <label class="sqa-server-panel__check-label sqa-server-panel__stop-academies">
                            <input type="checkbox" x-model="stopAcademies" :disabled="!canLaunchSelected"/>
                            <span>Parar las Academias mientras dure la partida</span>
                        </label>
                        <p class="sqa-server-panel__plain-hint">Vuelven a arrancar al parar la partida.</p>
                        <div x-show="hasSelected" x-cloak>
                            <label class="sqa-server-panel__check-label">
                                <input type="checkbox" :checked="effectiveOdin" @change="setLaunchOdin($event.target.checked)" :disabled="!canLaunchSelected || !!confirmation"/>
                                <span>Grabar con ODIN</span>
                            </label>
                            <p class="sqa-server-panel__plain-hint" x-text="odinHint()"></p>
                        </div>
                        <button type="button" class="sqa-server-panel__launch-button" :disabled="!canLaunchSelected || !odinProfileComplete" @click="command('operativos', 'operativos', 'lanzar')">
                            <svg viewBox="0 0 24 24" width="17" height="17" aria-hidden="true"><path fill="currentColor" d="M8 5v14l11-7z"/></svg>
                            <span x-text="isBusy('operativos') ? 'Enviando…' : launchLabel()"></span>
                        </button>
                    </div>
                </article>
                @include('filament.pages.servidores-juego-arranque-automatico')
            </section>
        </div>

        <section x-show="activeView === 'servers'" class="sqa-server-panel__register" aria-labelledby="sqa-log-title" wire:ignore>
            <div class="sqa-server-panel__section-title"><h2 id="sqa-log-title">Registro</h2><span>Acciones enviadas desde la web</span></div>
            <div class="sqa-server-panel__card sqa-server-panel__log">
                <template x-for="(entry, index) in log" :key="index">
                    <div class="sqa-server-panel__log-row"><span x-text="entry.at"></span><span x-text="entry.text"></span></div>
                </template>
            </div>
        </section>

        <div class="sqa-server-panel__footer-meta" x-show="connected" wire:ignore>
            SQA Mission Control <span x-show="version" x-text="'· versión ' + version"></span>
            <span x-show="mode" x-text="'· modo ' + mode"></span>
            <span x-show="readOnly">· solo lectura</span>
        </div>

        <div class="sqa-server-panel__toasts" aria-live="polite" wire:ignore>
            <template x-for="toast in toasts" :key="toast.id">
                <button type="button" class="sqa-server-panel__toast" :class="'sqa-server-panel__toast--' + toast.type" :role="toast.type === 'error' ? 'alert' : 'status'" @click="dismissNotice(toast.id)" :title="'Clic para cerrar'">
                    <span x-text="toast.message"></span><span aria-hidden="true">×</span>
                </button>
            </template>
        </div>

        <dialog wire:ignore class="sqa-server-panel__modal" x-ref="serverConfirm" aria-labelledby="sqa-confirm-title" aria-describedby="sqa-confirm-description" @cancel.prevent="closeConfirm()">
            <div class="sqa-server-panel__modal-body">
                <h3 id="sqa-confirm-title" x-text="confirmation?.title || ''"></h3>
                <p id="sqa-confirm-description" x-text="confirmation?.message || ''"></p>
                <dl class="sqa-server-panel__modal-rows" x-show="confirmation?.rows?.length">
                    <template x-for="(row,index) in (confirmation?.rows || [])" :key="index">
                        <div class="sqa-server-panel__modal-row"><dt x-text="row[0]"></dt><dd :class="{'sqa-server-panel__modal-highlight':row[2] === 'highlight'}" x-text="row[1]"></dd></div>
                    </template>
                </dl>
                <p class="sqa-server-panel__modal-warning" x-show="confirmation?.warning" x-text="confirmation?.warning || ''"></p>
                <p class="sqa-server-panel__modal-warning" role="status" x-show="confirmationProblem" x-text="confirmationProblem"></p>
                <div class="sqa-server-panel__modal-buttons">
                    <button type="button" x-ref="cancelServerConfirm" autofocus class="sqa-server-panel__btn sqa-server-panel__btn--neutral" @click="closeConfirm()">Cancelar</button>
                    <button type="button" class="sqa-server-panel__btn" :class="confirmation?.danger ? 'sqa-server-panel__btn--danger' : 'sqa-server-panel__btn--amber'" @click="acceptConfirm()" x-text="confirmation?.accept || 'Confirmar'" :disabled="!!confirmationProblem"></button>
                </div>
            </div>
        </dialog>

        {{-- Logs is a complete read-only tab, matching Mission Control 0.9.2. --}}
        <section wire:ignore x-show="activeView === 'logs'" x-cloak
            class="sqa-server-panel__logs-view" aria-labelledby="sqa-server-logs-title">
            <div class="sqa-server-panel__logs-body">
                <header class="sqa-server-panel__logs-header">
                    <div>
                        <h2 id="sqa-server-logs-title">Logs de los servidores</h2>
                        <p>Los .rpt de Arma: el servidor y sus headless clients. Solo lectura; las contraseñas salen tapadas con ***.</p>
                    </div>

                </header>
                <div class="sqa-server-panel__logs-toolbar">
                    <label class="sqa-server-panel__logs-server">
                        <span>Servidor</span>
                        <select :value="logServer" @change="openLogs($event.target.value)">
                            <option value="operativos">ArmA 3 Operativos</option>
                            <template x-for="academy in academies" :key="academy.id"><option :value="academy.id" x-text="academy.name"></option></template>
                        </select>
                    </label>
                    <label class="sqa-server-panel__logs-file">
                        <span>Archivo</span>
                        <select :disabled="logCatalogLoading || !logFiles.length"
                                :value="logIndex" @change="selectLog($event.target.value)">
                            <option value="-1" disabled>Selecciona un archivo</option>
                            <template x-for="(file,i) in logFiles" :key="file.source + ':' + file.name">
                                <option :value="i" x-text="file.label"></option>
                            </template>
                        </select>
                    </label>
                    <label class="sqa-server-panel__logs-filter">
                        <span>Filtrar</span>
                        <input type="search" x-model.debounce.250ms="logFilter"
                               placeholder="Texto en la línea…" autocomplete="off">
                    </label>
                    <div class="sqa-server-panel__logs-toggles">
                        <label><input type="checkbox" x-model="logErrorsOnly"><span>Solo errores y avisos</span></label>
                        <label><input type="checkbox" x-model="logFollow"><span>Seguir en directo</span></label>
                    </div>
                    <button type="button" class="sqa-server-panel__btn sqa-server-panel__btn--neutral" @click="openLogs(logServer)">Recargar</button>
                    <a class="sqa-server-panel__btn sqa-server-panel__btn--neutral sqa-server-panel__logs-download"
                       x-show="!!logDownloadUrl" :href="logDownloadUrl" download>Descargar entero</a>
                </div>
                <p class="sqa-server-panel__logs-status" x-text="logStatus" role="status" aria-live="polite"></p>
                <pre x-ref="logOutput" class="sqa-server-panel__logs-output"
                     aria-label="Contenido del log (texto sin formato)" tabindex="0"></pre>
            </div>
        </section>
    </div>
    @endif
    <x-filament::modal id="odin-manual-check" width="lg">
        <x-slot name="heading">Comprobación ODIN</x-slot>
        @if ($odinCheckResult)
            <div class="sqa-server-panel__settings-message" role="status">
                <strong>{{ match ($odinCheckResult['status']) { 'recording' => 'Grabando', 'missing' => 'No está grabando', 'waiting' => 'Esperando jugadores', 'disabled' => 'Deshabilitado', 'unexpected' => 'Grabación inesperada', 'unauthorized' => 'Autorización no verificada', default => 'Sin verificar' } }}</strong>
                <pre style="white-space:pre-wrap">{{ $odinCheckResult['message'] }}</pre>
                <p>{{ $odinCheckResult['sent'] ? 'Mensaje enviado al grupo SERVER.' : 'Telegram no enviado: revisa la configuración o conexión.' }}</p>
            </div>
        @endif
    </x-filament::modal>
</x-filament-panels::page>
