<?php
namespace App\Filament\Resources\StatisticBadges\Pages;
use App\Filament\Resources\StatisticBadges\StatisticBadgeResource;
use App\Services\Statistics\BadgeService;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
class ListStatisticBadges extends ListRecords
{
    protected static string $resource=StatisticBadgeResource::class;
    protected function getHeaderActions(): array
    {
        return [CreateAction::make(),Action::make('refresh')->label('Recalcular insignias')->action(function(){
            abort_unless(StatisticBadgeResource::canViewAny(),403);
            $n=app(BadgeService::class)->refresh();
            Notification::make()->title("Insignias actualizadas: $n")->success()->send();
        })];
    }
}
