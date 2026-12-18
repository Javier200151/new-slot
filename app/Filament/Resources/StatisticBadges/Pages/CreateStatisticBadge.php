<?php
namespace App\Filament\Resources\StatisticBadges\Pages;
use App\Filament\Resources\StatisticBadges\StatisticBadgeResource;
use App\Services\Statistics\BadgeService;
use Filament\Resources\Pages\CreateRecord;
class CreateStatisticBadge extends CreateRecord
{
    protected static string $resource=StatisticBadgeResource::class;
    protected function afterCreate(): void { app(BadgeService::class)->refresh(); }
}
