<?php

namespace App\Filament\Resources\TreasurySettings\Pages;

use App\Filament\Resources\TreasurySettings\TreasurySettingResource;
use App\Filament\Pages\MarkTreasuryPayment;
use Filament\Actions\Action;
use App\Models\MemberProcedureSetting;
use Filament\Resources\Pages\ListRecords;

class ListTreasurySettings extends ListRecords
{
    protected static string $resource = TreasurySettingResource::class;

    public function mount(): void
    {
        MemberProcedureSetting::current();
        parent::mount();
    }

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
