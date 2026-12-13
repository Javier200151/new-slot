<?php

namespace App\Filament\Resources\TreasurySettings\Pages;

use App\Filament\Resources\TreasurySettings\TreasurySettingResource;
use App\Filament\Pages\MarkTreasuryPayment;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Enums\Width;

class EditTreasurySetting extends EditRecord
{
    protected static string $resource = TreasurySettingResource::class;

    protected Width | string | null $maxContentWidth = Width::Full;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('registerPayments')
                ->label('Marcar pago de cuota')
                ->icon('heroicon-o-banknotes')
                ->url(fn (): string => MarkTreasuryPayment::getUrl())
                ->visible(fn (): bool => MarkTreasuryPayment::canAccess()),
        ];
    }
}
