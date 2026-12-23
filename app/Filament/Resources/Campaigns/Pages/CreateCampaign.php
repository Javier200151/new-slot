<?php

namespace App\Filament\Resources\Campaigns\Pages;

use App\Filament\Resources\Campaigns\CampaignResource;
use App\Filament\Resources\Activities\Pages\Concerns\ConfirmsPboReplacement;
use App\Support\ActivityPbo;
use App\Models\Activity;
use App\Models\Campaign;
use App\Services\ActivityPboExportService;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class CreateCampaign extends CreateRecord
{
    use ConfirmsPboReplacement;

    protected static string $resource = CampaignResource::class;

    protected function afterCreate(): void
    {
        if ($this->record->persistent && $this->record->pbo_path) {
            app(ActivityPboExportService::class)->queueKey('campaign:' . $this->record->id,
                replaceApproved: $this->approvedPboReplacementName !== null);
        }
        $this->resetPboUploadTracking();
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        if (! ($data['persistent'] ?? true)) {
            unset($data['pbo_path'], $data['pbo']);
            return $data;
        }
        if (filled($data['pbo_path'] ?? null)) {
            $path = $data['pbo_path'];
            if (! is_string($path) || ! $this->isPendingPboPath($path)) {
                throw ValidationException::withMessages(['data.pbo_path' => 'Sube un PBO válido.']);
            }
            $filename = strtolower(basename($path));
            if (Activity::query()->whereRaw('LOWER(pbo) = ?', [$filename])->whereNotNull('pbo_path')->exists()
                || Campaign::query()->where('persistent', true)->whereRaw('LOWER(pbo) = ?', [$filename])->exists()) {
                throw ValidationException::withMessages(['data.pbo_path' =>
                    'Este nombre PBO ya pertenece a otra actividad o campaña.']);
            }
            $this->assertPboReplacementApproved($path);
            $data['pbo'] = basename($path);
            $data['pbo_size_bytes'] = Storage::disk('local')->size($path);
            $data['pbo_uploaded_by'] = auth()->id();
            $data['pbo_uploaded_at'] = now();
        }
        return $data;
    }
}
