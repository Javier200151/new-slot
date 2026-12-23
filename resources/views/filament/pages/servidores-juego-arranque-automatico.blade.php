        <section class="sqa-server-panel__card sqa-server-panel__settings-card sqa-server-panel__auto-card" wire:init="reloadAutoSettings" wire:poll.30s="reloadAutoSettings">            <div class="sqa-server-panel__settings-head">
                <div>
                    <h2>Lanzamiento automático <span class="sqa-mc-auto-badge {{ $autoLaunchEnabled ? 'is-on' : '' }}">{{ $autoLaunchEnabled ? 'Activado' : 'Desactivado' }}</span></h2>
                </div>

            </div>

            @if (! $autoSettingsLoaded && ! $autoSettingsError)
                <p class="sqa-server-panel__settings-help" role="status">Consultando el arranque automático de Mission Control...</p>
            @endif
            @if ($autoSettingsError)
                <div class="sqa-server-panel__settings-alert" role="status">{{ $autoSettingsError }}</div>
            @endif
            <div class="sqa-server-panel__settings-form sqa-mc-auto-form">
                <label class="sqa-server-panel__settings-check">
                    <input type="checkbox" wire:model.change="autoLaunchEnabled" wire:change="saveAutoLaunchSettings" @disabled(! $autoSettingsLoaded || ! $this->canConfigureServers())>
                    <span>Levantar solas las operaciones del calendario</span>
                </label>
                <label class="sqa-server-panel__settings-field sqa-server-panel__settings-field--compact">
                    <span>min antes</span>
                    <input type="number" min="5" max="60" step="1" wire:model.change="autoLaunchMinutes" wire:change="saveAutoLaunchSettings" @disabled(! $autoSettingsLoaded || ! $this->canConfigureServers())>
                    @error('autoLaunchMinutes') <small class="sqa-server-panel__settings-error">{{ $message }}</small> @enderror
                </label>

            </div>
            <p class="sqa-server-panel__settings-help">Para las Academias que estén vacías. Nunca para una partida: al acabar, pulsa Parar (y las Academias vuelven).</p>

            @if (config('odin.launch_enabled'))
                <p class="sqa-server-panel__settings-help">ODIN: {{ config('odin.automatic_policy_enabled') && config('odin.require_web_policy') ? 'los arranques manuales mantienen su política y los automáticos requieren un evento y PBO verificados. El bot de servidores supervisa las muestras reales desde los diez minutos de arranque.' : (config('odin.require_web_policy') ? 'se requiere autorización web; los arranques automáticos sin política reconocida quedan bloqueados.' : 'los lanzamientos sin política reconocida pueden grabar de forma autónoma.') }}</p>
            @endif

            <div class="sqa-server-panel__settings-events">
                <h3>Eventos del calendario</h3>
                @forelse ($autoLaunchEvents as $event)
                    @php
                        $eventId = (int) ($event['evento_id'] ?? 0);
                        $included = (bool) ($event['automatico'] ?? true);
                    @endphp
                    <div class="sqa-server-panel__settings-event" wire:key="sqa-mc-event-{{ $eventId }}">
                        <div>
                            <strong>{{ $event['nombre'] ?? 'Evento' }}</strong>
                            <small>{{ isset($event['fecha']) ? \Illuminate\Support\Carbon::parse($event['fecha'])->setTimezone('Europe/Madrid')->format('d/m H:i') : '' }} · {{ match ($event['estado'] ?? '') { 'pendiente' => 'Pendiente', 'lanzando' => 'Arrancando', 'lanzado' => 'Levantado solo', 'ya_en_marcha' => 'Ya en marcha', 'fallido' => 'No se pudo levantar', 'no_lanzado' => 'No se levanta solo', default => $event['estado'] ?? 'Pendiente' } }}</small>
                            @if (! empty($event['problema']))
                                <small class="sqa-server-panel__settings-error">No se podrá levantar: {{ $event['problema'] }}</small>
                            @endif
                        </div>
                        @if ($this->canConfigureServers() && $autoSettingsLoaded && $eventId > 0)
                            <label class="sqa-server-panel__settings-check sqa-server-panel__settings-check--event">
                                <input type="checkbox" @checked($included) wire:click="setAutomaticEvent({{ $eventId }}, {{ $included ? 'false' : 'true' }})" wire:loading.attr="disabled" wire:target="setAutomaticEvent">
                                <span>Se levantará solo</span>
                            </label>
                        @else
                            <span>{{ $included ? 'Incluido' : 'Excluido' }}</span>
                        @endif
                    </div>
                @empty
                    <p class="sqa-server-panel__settings-help">{{ $autoSettingsLoaded ? 'No hay operaciones próximas en el calendario.' : 'Cargando calendario.' }}</p>
                @endforelse
            </div>
            <details class="sqa-mc-auto-notices" @if ($autoLaunchNotices === []) style="display:none" @endif>
                <summary>Últimos avisos a los admins</summary>
                @foreach ($autoLaunchNotices as $notice)
                    <p class="sqa-mc-auto-notice {{ ($notice['tipo'] ?? '') === 'fallo' || ($notice['tipo'] ?? '') === 'problema' ? 'is-error' : '' }}">
                        <time>{{ isset($notice['fecha']) ? \Illuminate\Support\Carbon::parse($notice['fecha'])->setTimezone('Europe/Madrid')->format('d/m H:i') : '' }}</time>
                        {{ $notice['mensaje'] ?? '' }}
                    </p>
                @endforeach
            </details>
        </section>
