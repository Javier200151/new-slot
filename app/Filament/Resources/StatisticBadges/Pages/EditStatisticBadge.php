<?php
namespace App\Filament\Resources\StatisticBadges\Pages;
use App\Filament\Resources\StatisticBadges\StatisticBadgeResource;
use App\Services\Statistics\BadgeService;
use Filament\Resources\Pages\EditRecord;
class EditStatisticBadge extends EditRecord
{
    protected static string $resource=StatisticBadgeResource::class;
    protected function afterSave(): void
    {
        if(!$this->record->is_active)$this->record->forceFill(['holder_id'=>null,'holder_value'=>null])->saveQuietly();
        app(BadgeService::class)->refresh();
    }
}
