<?php

namespace App\Filament\Resources\Campaigns\Pages;

use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Activities\Pages\Concerns\ConfirmsPboReplacement;
use App\Services\PersistentCampaignPbo;
use App\Models\Activity;
use App\Models\Campaign;
use App\Services\ActivityPboExportService;
use App\Support\ActivityPbo;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class EditCampaign extends EditRecord
{
    use ConfirmsPboReplacement;

    protected static string $resource = CampaignResource::class;
    private ?string $previousCampaignPbo = null;

    protected function mutateFormDataBeforeSave(array $data): array
    {
        $this->previousCampaignPbo = $this->record->pbo_path;
        if ((bool) ($data['persistent'] ?? $this->record->persistent) !== (bool) $this->record->persistent
            && $this->record->activities()->exists()) {
            throw ValidationException::withMessages(['data.persistent' =>
                'No puedes cambiar el tipo de una campaña con actividades vinculadas: evita mezclar PBO independientes y persistentes.']);
        }
        if ($this->record->persistent && ! ($data['persistent'] ?? true)
            && $this->record->pbo_path) {
            throw ValidationException::withMessages(['data.persistent' =>
                'Elimina y guarda primero el PBO compartido antes de convertir la campaña en no persistente.']);
        }
        if (! $this->record->persistent && ! ($data['persistent'] ?? false)) {
            unset($data['pbo_path'], $data['pbo']);
            return $data;
        }
        $newPath = $data['pbo_path'] ?? null;
        if ($newPath !== $this->record->pbo_path) {
            if (filled($newPath)) {
                if (! is_string($newPath) || ! ActivityPbo::isOwnStoredPath($newPath)
                    || ! Storage::disk('local')->exists($newPath)
                    || ! $this->isPendingPboPath($newPath)) {
                    throw ValidationException::withMessages(['data.pbo_path' => 'La subida del PBO no está validada.']);
                }
                if ($this->record->pbo_path && basename($newPath) !== basename($this->record->pbo_path)) {
                    throw ValidationException::withMessages(['data.pbo_path' =>
                        'Debes mantener exactamente el nombre del PBO anterior para preservar ALiVE.']);
                }
                $filename = strtolower(basename($newPath));
                $externalActivity = Activity::query()->where(function ($query): void {
                    $query->whereNull('campaign_id')->orWhere('campaign_id', '!=', $this->record->id);
                })->whereRaw('LOWER(pbo) = ?', [$filename])->whereNotNull('pbo_path')->exists();
                $externalCampaign = Campaign::query()->whereKeyNot($this->record->id)
                    ->where('persistent', true)->whereRaw('LOWER(pbo) = ?', [$filename])
                    ->whereNotNull('pbo_path')->exists();
                if ($externalActivity || $externalCampaign) {
                    throw ValidationException::withMessages(['data.pbo_path' =>
                        'Este nombre PBO ya pertenece a otra campaña o actividad. No se puede sobrescribir en Windows.']);
                }
                $this->assertPboReplacementApproved($newPath, $this->record->pbo_path);
                $data['pbo'] = basename($newPath);
                $data['pbo_size_bytes'] = Storage::disk('local')->size($newPath);
                $data['pbo_uploaded_by'] = auth()->id();
                $data['pbo_uploaded_at'] = now();
            } else {
                foreach (['pbo', 'pbo_size_bytes', 'pbo_uploaded_by', 'pbo_uploaded_at'] as $name) {
                    $data[$name] = null;
                }
            }
        } else {
            foreach (['pbo', 'pbo_size_bytes', 'pbo_uploaded_by', 'pbo_uploaded_at'] as $name) {
                unset($data[$name]);
            }
        }
        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return DB::transaction(function () use ($record, $data): Model {
            $record->update($data);
            app(PersistentCampaignPbo::class)->propagate($record);
            return $record;
        });
    }

    protected function afterSave(): void
    {
        if ($this->previousCampaignPbo !== $this->record->pbo_path && $this->record->persistent) {
            app(ActivityPboExportService::class)->queueKey('campaign:' . $this->record->id,
                replaceApproved: $this->approvedPboReplacementName !== null);
            // Keep the previous private blob for recovery until Windows sync is verified.
        }
        $this->resetPboUploadTracking();
    }

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
