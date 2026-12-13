<?php

namespace App\Filament\Pages;

use App\Services\Treasury\TreasuryPaymentException;
use App\Services\Treasury\TreasuryPaymentService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Enums\Width;
use Livewire\Attributes\Locked;
use Throwable;
use UnitEnum;

class MarkTreasuryPayment extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'Tesorería';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';
    protected static ?string $navigationLabel = 'Marcar pago de cuota';
    protected static ?string $title = 'Marcar pago de cuota';
    protected static ?string $slug = 'marcar-pago-cuota';
    protected static ?int $navigationSort = 2;
    protected string $view = 'filament.pages.mark-treasury-payment';
    protected Width|string|null $maxContentWidth = Width::Full;

    #[Locked]
    public array $players = [];
    #[Locked]
    public array $selected = [];
    #[Locked]
    public int $omitted = 0;
    #[Locked]
    public bool $loaded = false;
    #[Locked]
    public bool $needsReview = false;
    #[Locked]
    public string $notice = '';
    #[Locked]
    public string $errorMessage = '';
    #[Locked]
    public int $limit = 40;
    public string $date = '';
    public string $amount = '9.00';
    public string $account = '';
    public string $search = '';
    public string $filter = 'all';
    public array $overrides = [];
    public array $confirmations = [];

    public static function canAccess(): bool
    {
        return TreasuryPaymentService::allowed();
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->date = now('Europe/Madrid')->toDateString();
    }

    public function hydrate(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function loadPlayers(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->errorMessage = '';
        try {
            $catalog = app(TreasuryPaymentService::class)->catalog();
            $this->players = $catalog['players'];
            $this->omitted = $catalog['omitted'];
            $this->loaded = true;
            $this->selected = [];
            $this->overrides = [];
            $this->confirmations = [];
            $this->needsReview = false;
        } catch (TreasuryPaymentException $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->loaded = false;
        } catch (Throwable $exception) {
            report($exception);
            $this->errorMessage = 'No se pudo leer Tesorería. Comprueba la conexión e inténtalo de nuevo.';
            $this->loaded = false;
        }
    }

    public function togglePlayer(int $id): void
    {
        abort_unless(static::canAccess(), 403);
        if (!$this->loaded || $this->needsReview || !isset($this->players[$id])) {
            return;
        }
        $this->notice = '';
        $this->errorMessage = '';
        if (in_array($id, $this->selected, true)) {
            $this->selected = array_values(array_filter($this->selected, fn ($selected) => $selected !== $id));
            unset($this->overrides[$id], $this->confirmations[$id]);
        } elseif (count($this->selected) < 100) {
            $this->selected[] = $id;
        } else {
            $this->errorMessage = 'Máximo 100 jugadores por lote.';
        }
    }

    public function updatedSearch(): void { $this->limit = 40; }
    public function updatedFilter(): void { $this->limit = 40; }

    public function showMore(): void
    {
        abort_unless(static::canAccess(), 403);
        $this->limit += 40;
    }

    public function matchingPlayers(): array
    {
        abort_unless(static::canAccess(), 403);
        $search = trim($this->search);
        return array_values(array_filter($this->players, function ($player) use ($search) {
            if (in_array($player['id'], $this->selected, true)) {
                return false; // Selected players remain visible above search results.
            }
            $paid = $player['paid'] === true || $player['sheet_paid'];
            $matches = match ($this->filter) {
                'pending' => $player['paid'] === false && !$paid,
                'paid' => $paid,
                'unknown' => $player['paid'] === null && !$paid,
                default => true,
            };
            return $matches && ($search === '' || mb_stripos($player['selector'], $search) !== false);
        }));
    }

    private function effectiveValue(int $id, string $key): mixed
    {
        $override = $this->overrides[$id][$key] ?? '';
        return $override === '' || $override === null ? $this->{$key} : $override;
    }

    public function total(): float
    {
        $total = 0;
        foreach ($this->selected as $id) {
            $amount = $this->effectiveValue($id, 'amount');
            if (is_scalar($amount) && preg_match('/^\d{1,5}(?:[.,]\d{1,2})?$/D', (string) $amount)) {
                $total += (int) round((float) str_replace(',', '.', (string) $amount) * 100);
            }
        }
        return $total / 100;
    }

    public function canSubmit(): bool
    {
        if (!$this->loaded || $this->needsReview || !$this->selected) {
            return false;
        }
        foreach ($this->selected as $id) {
            $player = $this->players[$id];
            $amount = $this->effectiveValue($id, 'amount');
            $date = $this->effectiveValue($id, 'date');
            if (!is_scalar($amount) || !preg_match('/^\d{1,5}(?:[.,]\d{1,2})?$/D', (string) $amount)
                || (float) str_replace(',', '.', (string) $amount) <= 0
                || !is_string($date) || $date === ''
                || !in_array($this->effectiveValue($id, 'account'), ['Banco', 'PayPal'], true)
                || (($player['paid'] !== false || $player['sheet_paid']) && ($this->confirmations[$id] ?? false) !== true)) {
                return false;
            }
        }
        return true;
    }

    public function registerPayments(): void
    {
        abort_unless(static::canAccess(), 403);
        if (!$this->loaded || $this->needsReview) {
            return;
        }
        $this->notice = '';
        $this->errorMessage = '';
        $payments = [];
        foreach ($this->selected as $id) {
            $player = $this->players[$id];
            $date = $this->effectiveValue($id, 'date');
            if (!is_string($date)) {
                $this->errorMessage = 'Fecha no válida.';
                return;
            }
            $payments[] = [
                'id' => $id,
                'selector' => $player['selector'],
                'date' => $date,
                'amount' => $this->effectiveValue($id, 'amount'),
                'account' => $this->effectiveValue($id, 'account'),
                'confirm' => ($this->confirmations[$id] ?? false) === true,
            ];
        }
        try {
            $registered = app(TreasuryPaymentService::class)->register($payments);
        } catch (TreasuryPaymentException $exception) {
            $this->errorMessage = $exception->getMessage();
            $this->needsReview = $exception->uncertain;
            return;
        } catch (Throwable $exception) {
            report($exception);
            $this->errorMessage = 'No se pudo completar la operación. Comprueba Movimientos antes de volver a registrar.';
            $this->needsReview = true;
            return;
        }
        $total = array_sum(array_column($registered, 'cents')) / 100;
        $this->notice = count($registered).' pagos registrados y verificados · '.number_format($total, 2, ',', '.').' € · filas '.implode(', ', array_column($registered, 'row')).'.';
        $this->selected = [];
        $this->overrides = [];
        $this->confirmations = [];
        $this->loadPlayers(); // Refresh independently; a read failure never retries a write.
    }
}
