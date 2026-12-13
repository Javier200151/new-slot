@php
    $id = $player['id'];
    $selected = in_array($id, $this->selected, true);
    $paid = $player['paid'] === true || $player['sheet_paid'];
    $warning = $paid || $player['paid'] === null;
@endphp
<div class="sqa-payment-player {{ $selected ? 'is-selected' : '' }}" wire:key="treasury-player-{{ $id }}">
    <button type="button" class="sqa-payment-player-choice" wire:click="togglePlayer({{ $id }})" wire:loading.attr="disabled" aria-pressed="{{ $selected ? 'true' : 'false' }}" @disabled($this->needsReview)>
        <span class="sqa-payment-checkbox" aria-hidden="true">{{ $selected ? '✓' : '' }}</span>
        <span class="sqa-payment-identity">
            <strong>{{ $player['nick'] }}</strong>
            <small>{{ $player['selector'] }} · {{ $player['state'] }}</small>
        </span>
        <span class="sqa-payment-badge {{ $paid ? 'is-paid' : ($warning ? 'is-unknown' : 'is-due') }}">
            @if($player['paid'] === true) Al corriente
            @elseif($player['sheet_paid']) Pagado en Excel
            @elseif($warning) Sin verificar
            @else Pendiente {{ number_format((float) $player['missing'], 2, ',', '.') }} €
            @endif
        </span>
    </button>
    @if($selected)
        <div class="sqa-payment-selected-details">
            @if($player['last_payment'])
                <small>Último pago: {{ $player['last_payment']['date'] }} · {{ number_format((float) $player['last_payment']['amount'], 2, ',', '.') }} €</small>
            @endif
            @if($warning)
                <label class="sqa-payment-warning">
                    <input type="checkbox" wire:model.live="confirmations.{{ $id }}" @disabled($this->needsReview)>
                    <span>{{ $paid ? 'Ya figura al corriente. Confirmo que es un nuevo pago real.' : 'No se pudo verificar su cuota. He comprobado que es un pago real.' }}</span>
                </label>
            @endif
            <details class="sqa-payment-overrides">
                <summary>Editar importe, fecha o cuenta de este jugador</summary>
                <div class="sqa-payment-grid">
                    <label>Fecha individual<input type="date" wire:model.blur="overrides.{{ $id }}.date" max="{{ now('Europe/Madrid')->toDateString() }}" @disabled($this->needsReview)></label>
                    <label>Importe individual (€)<input type="number" min="0.01" max="99999.99" step="0.01" inputmode="decimal" placeholder="{{ $this->amount }}" wire:model.blur="overrides.{{ $id }}.amount" @disabled($this->needsReview)></label>
                    <label>Cuenta individual<select wire:model.change="overrides.{{ $id }}.account" @disabled($this->needsReview)><option value="">Usar cuenta del lote</option><option value="Banco">Banco</option><option value="PayPal">PayPal</option></select></label>
                </div>
                <small>Los campos vacíos utilizan los valores del lote.</small>
            </details>
        </div>
    @endif
</div>
