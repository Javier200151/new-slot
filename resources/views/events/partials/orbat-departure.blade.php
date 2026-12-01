@php
    $departureResetGroups = auth()->check() && \Illuminate\Support\Facades\Schema::hasTable('event_orbat_markings')
        ? app(\App\Services\EventOrbatMarkingService::class)->departureResetChoices($event, auth()->user())
        : [];
@endphp
            @if(! empty($departureResetGroups))
                <dialog class="event-unregister-dialog" data-event-unregister-markings-dialog
                        data-marking-reset-groups="{{ json_encode($departureResetGroups, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG) }}">
                    <div class="event-unregister-dialog__panel">
                        <header>
                            <div>
                                <span>Configuraciones tácticas guardadas</span>
                                <small>Antes de desapuntarte</small>
                            </div>
                            <button type="button" class="event-unregister-dialog__close" data-marking-exit-cancel aria-label="Cancelar">×</button>
                        </header>
                        <p>Eres la última persona que editó la organización de estas escuadras:</p>
                        <ul class="orbat-departure-groups">
                            @foreach($departureResetGroups as $resetGroup)
                                <li>
                                    <strong>{{ $resetGroup['group'] }}</strong>
                                    <span>· {{ $resetGroup['players'] }} integrantes</span>
                                    @if(! empty($resetGroup['details']))
                                        <ul class="orbat-departure-details">
                                            @foreach($resetGroup['details'] as $detail)
                                                <li>
                                                    {{ $detail['number'] ?? '—' }}.- {{ $detail['name'] }}
                                                    · {{ ['white' => 'Blanco', 'green' => 'Verde', 'yellow' => 'Amarillo', 'red' => 'Rojo', 'blue' => 'Azul'][$detail['color']] ?? 'Blanco' }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                        <p>¿Quieres borrarla? Si aceptas, se eliminarán los números, colores, títulos y segundos al mando de esas escuadras. Si la conservas, los demás seguirán viendo los datos.</p>
                        <footer class="orbat-departure-actions">
                            <button type="button" class="btn btn-outline" data-marking-exit-keep>Conservar numeraciones</button>
                            <button type="button" class="btn" data-marking-exit-clear>Eliminar configuraciones</button>
                            <button type="button" class="btn btn-outline" data-marking-exit-cancel>Cancelar salida</button>
                        </footer>
                    </div>
                </dialog>
            @endif

