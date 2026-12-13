<x-filament-panels::page>
    <link rel="stylesheet" href="{{ asset('css/filament-treasury-payments.css') }}?v={{ filemtime(public_path('css/filament-treasury-payments.css')) }}">
    <div class="sqa-payments" wire:init="loadPlayers">
        <div class="sqa-payment-card">
            <div class="sqa-payment-top">
                <div>
                    <h2>Registrar cuotas en Movimientos</h2>
                    <p>Selecciona los jugadores que han pagado. Se escribirá una fila por jugador en el Excel de Tesorería.</p>
                    <p>Los pagos anteriores se insertan por fecha, sin cambiar su importe ni el concepto de los movimientos existentes. No edites Movimientos desde Google Sheets mientras registras un lote.</p>
                    @if(count($this->players))<small>Cuotas de referencia: {{ array_values($this->players)[0]['quarter'] }}</small>@endif
                </div>
                <button type="button" class="sqa-payment-secondary" wire:click="loadPlayers" wire:loading.attr="disabled">{{ $this->needsReview ? 'He revisado Movimientos · Recargar' : 'Actualizar jugadores' }}</button>
            </div>
            @if($this->notice)<p class="sqa-payment-success" role="status">{{ $this->notice }}</p>@endif
            @if($this->errorMessage)<p class="sqa-payment-error" role="alert">{{ $this->errorMessage }}</p>@endif
            @if($this->omitted)<p class="sqa-payment-error" role="status">{{ $this->omitted }} jugadores no disponibles por ID, nick o selector ambiguo. Corrige su ficha en Jugadores antes de registrar pagos.</p>@endif
            <p wire:loading wire:target="loadPlayers,registerPayments" role="status">Consultando Tesorería…</p>
        </div>
        @if($this->loaded)
            <form wire:submit="registerPayments" class="sqa-payment-form">
                <fieldset class="sqa-payment-card sqa-payment-grid" @disabled($this->needsReview)>
                    <legend>Datos del lote</legend>
                    <label>Fecha del pago<input type="date" wire:model.blur="date" max="{{ now('Europe/Madrid')->toDateString() }}"></label>
                    <label>Importe por jugador (€)<input type="number" step="0.01" min="0.01" max="99999.99" inputmode="decimal" wire:model.blur="amount"></label>
                    <fieldset class="sqa-payment-accounts">
                        <legend>Cuenta de destino</legend>
                        <label><input type="radio" name="treasury-payment-account" value="Banco" wire:model.live="account"> Banco</label>
                        <label><input type="radio" name="treasury-payment-account" value="PayPal" wire:model.live="account"> PayPal</label>
                    </fieldset>
                </fieldset>
                @if(count($this->selected))
                    <section class="sqa-payment-card" aria-label="Jugadores seleccionados">
                        <h2>Seleccionados ({{ count($this->selected) }})</h2>
                        <div class="sqa-payment-list">
                            @foreach($this->selected as $id)
                                @include('filament.pages.partials.treasury-payment-player', ['player' => $this->players[$id]])
                            @endforeach
                        </div>
                    </section>
                @endif
                <section class="sqa-payment-card" aria-label="Buscar jugadores">
                    <h2>Jugadores</h2>
                    <div class="sqa-payment-grid sqa-payment-search">
                        <label>Buscar por nick o ID<input type="search" wire:model.live.debounce.250ms="search" placeholder="Ej. Mauro365 o 029"></label>
                        <label>Estado de cuota<select wire:model.live="filter"><option value="all">Todos</option><option value="pending">Pendientes</option><option value="paid">Al corriente</option><option value="unknown">Sin verificar</option></select></label>
                    </div>
                    @php($matches = $this->matchingPlayers())
                    <div class="sqa-payment-list">
                        @forelse(array_slice($matches, 0, $this->limit) as $player)
                            @include('filament.pages.partials.treasury-payment-player', ['player' => $player])
                        @empty
                            <p>No hay más jugadores con estos filtros.</p>
                        @endforelse
                    </div>
                    @if(count($matches) > $this->limit)<button type="button" class="sqa-payment-secondary" wire:click="showMore" wire:loading.attr="disabled">Mostrar más ({{ count($matches) - $this->limit }})</button>@endif
                </section>
                <div class="sqa-payment-bar">
                    <div><small>{{ count($this->selected) }} jugadores seleccionados</small>@if($this->selected && !$this->canSubmit() && !$this->needsReview)<small>Completa importe, fecha, cuenta y confirmaciones.</small>@endif<strong>{{ number_format($this->total(), 2, ',', '.') }} €</strong></div>
                    <button type="submit" class="sqa-payment-primary" wire:loading.attr="disabled" @disabled(!$this->canSubmit())>Registrar pagos</button>
                </div>
            </form>
        @endif
    </div>
</x-filament-panels::page>
