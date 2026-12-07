<?php

namespace App\Filament\Resources\GameMaps\Pages;

use App\Filament\Resources\GameMaps\GameMapResource;
use App\Services\Odin\OdinMapImport;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Filament\Resources\Pages\EditRecord;

class EditGameMap extends EditRecord
{
    protected static string $resource = GameMapResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('associateOdinTerrain')
                ->label('Asociar cartografía de Odín')
                ->icon('heroicon-o-map')
                ->visible(fn (): bool => $this->canAssociateOdinTerrain() && app(OdinMapImport::class)->available() !== [])
                ->modalHeading('Asociar terreno original de Odín')
                ->modalDescription('Selecciona el terreno exacto. Se importarán sus metadatos y capas originales. No se modificará la imagen de presentación ni los otros campos del mapa.')
                ->modalSubmitActionLabel('Asociar e importar')
                ->schema([
                    Select::make('world')->label('Terreno pendiente de asociación')
                        ->options(fn (): array => app(OdinMapImport::class)->available())
                        ->searchable()->required(),
                ])
                ->action(function (array $data): void {
                    Gate::authorize('update', $this->record);
                    if (! $this->canAssociateOdinTerrain()) {
                        throw ValidationException::withMessages(['world' => 'El mapa ya tiene cartografía o hay cambios sin guardar.']);
                    }
                    try {
                        app(OdinMapImport::class)->associate($this->record, (string) $data['world']);
                    } catch (\InvalidArgumentException $error) {
                        Notification::make()->danger()->title('No se pudo asociar el terreno')->body($error->getMessage())->send();
                        return;
                    } catch (\Throwable $error) {
                        report($error);
                        Notification::make()->danger()->title('No se pudo importar la cartografía')->body('Actualiza la lista y comprueba el almacenamiento.')->send();
                        return;
                    }
                    $this->record->refresh();
                    $this->refreshFormData(OdinMapImport::FIELDS);
                    Notification::make()->success()->title('Cartografía de Odín asociada')->send();
                }),
            DeleteAction::make(),
        ];
    }
    private function canAssociateOdinTerrain(): bool
    {
        if (! app(OdinMapImport::class)->canAssociate($this->record)) { return false; }
        if ((string) ($this->data['platform_id'] ?? $this->record->platform_id) !== (string) $this->record->platform_id) { return false; }
        foreach (OdinMapImport::FIELDS as $field) {
            if (filled($this->data[$field] ?? null)) { return false; }
        }
        return true;
    }
}
