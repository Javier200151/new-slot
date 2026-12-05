<?php

namespace App\Filament\Resources\Activities\Pages\Concerns;

use App\Services\ActivityPboExportService;
use App\Services\PersistentCampaignPbo;
use App\Support\ActivityPbo;
use Filament\Actions\Action;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

trait ConfirmsPboReplacement
{
    /** Confirmation applies to one uploaded basename, not all future changes. */
    #[Locked]
    public ?string $approvedPboReplacementName = null;

    #[Locked]
    public ?string $pendingPboPath = null;

    #[Locked]
    public ?string $pendingPboUploadKey = null;

    /** Only a path actually stored by this form is eligible on a later save attempt. */
    public function isPendingPboPath(string $file): bool
    {
        return $this->pendingPboPath === $file && ActivityPbo::isOwnStoredPath($file)
            && Storage::disk('local')->exists($file);
    }

    protected function currentPboUpload(): TemporaryUploadedFile|string|null
    {
        $state = $this->data['pbo_path'] ?? null;
        foreach (is_array($state) ? $state : [$state] as $file) {
            if ($file instanceof TemporaryUploadedFile || is_string($file)) { return $file; }
        }
        return null;
    }

    protected function currentPboFilename(): ?string
    {
        $file = $this->currentPboUpload();
        if ($file instanceof TemporaryUploadedFile) { return $file->getClientOriginalName(); }
        return is_string($file) && $this->isPendingPboPath($file) ? basename($file) : null;
    }

    protected function rememberStoredPbo(string $path, string $uploadKey): void
    {
        // Even if the reactive upload hook was missed, a different temporary
        // upload must never inherit an approval for an earlier file.
        if ($this->pendingPboUploadKey !== $uploadKey) {
            $this->approvedPboReplacementName = null;
        }
        $this->pendingPboUploadKey = $uploadKey;
        $this->pendingPboPath = $path;
    }

    protected function resetPboUploadTracking(): void
    {
        $this->approvedPboReplacementName = null;
        $this->pendingPboPath = null;
        $this->pendingPboUploadKey = null;
    }

    /** Called by FileUpload immediately after a temporary PBO has arrived. */
    public function checkPboReplacement(string $filename): void
    {
        $upload = $this->currentPboUpload();
        if (! $upload instanceof TemporaryUploadedFile || $upload->getClientOriginalName() !== $filename
            || ! ActivityPbo::validFilename($filename)) { return; }
        $key = $upload->getFilename();
        if ($this->pendingPboUploadKey !== $key) {
            $this->resetPboUploadTracking();
            $this->pendingPboUploadKey = $key;
        }

        if ($this->approvedPboReplacementName === $filename) { return; }
        if (app(ActivityPboExportService::class)->replacementRequired($filename, $this->record?->id)) {
            $this->mountAction('approvePboReplacement', ['filename' => $filename]);
        } else {
            $this->dispatch('sqa-activity-pbo-uploaded');
        }
    }

    /** Removing an existing PBO changes form state only until Save succeeds. */
    public function notifyPboRemoved(): void
    {
        $this->resetPboUploadTracking();
        $this->dispatch('sqa-activity-pbo-removed');
    }

    public function rejectPboReplacement(): void
    {
        $this->resetPboUploadTracking();
        $old = $this->record?->pbo_path;
        $this->data['pbo_path'] = $old ? [(string) Str::uuid() => $old] : [];
    }

    public function approvePboReplacementAction(): Action
    {
        return Action::make('approvePboReplacement')
            ->modal()
            ->visible(fn (): bool => $this->currentPboFilename() !== null)
            ->modalHeading('Ya existe un PBO con este nombre')
            ->modalDescription(function (array $arguments): string {
                $filename = (string) ($arguments['filename'] ?? '');
                $campaignId = (int) ($this->data['campaign_id'] ?? $this->record?->campaign_id ?? 0);
                if (PersistentCampaignPbo::campaignKey($campaignId)) {
                    $others = \App\Models\Activity::withTrashed()->where('campaign_id', $campaignId)
                        ->whereNotNull('pbo_path')->pluck('name')->take(10)->implode(', ');
                    if ($others) { return 'Al sustituir ' . $filename . ' también actualizarás las actividades de la campaña: ' . $others . '.'; }
                }
                return 'El archivo ' . $filename . ' ya existe. ¿Quieres reemplazarlo?';
            })
            ->modalSubmitActionLabel('Reemplazar archivo')
            ->modalCancelAction(false)
            ->modalCloseButton(false)
            ->closeModalByClickingAway(false)
            ->closeModalByEscaping(false)
            ->extraModalFooterActions([
                Action::make('cancelPboUpload')
                    ->label('Cancelar subida')
                    ->color('gray')
                    ->action(fn () => $this->rejectPboReplacement())
                    ->cancelParentActions(),
            ])
            ->action(function (array $arguments): void {
                $filename = (string) ($arguments['filename'] ?? '');
                if (! ActivityPbo::validFilename($filename) || $filename !== $this->currentPboFilename()) {
                    return;
                }
                $upload = $this->currentPboUpload();
                if ($upload instanceof TemporaryUploadedFile) {
                    $this->pendingPboUploadKey = $upload->getFilename();
                }
                $this->approvedPboReplacementName = $filename;
                // The ordinary Save button, or the existing save prompt, persists the upload.
                $this->dispatch('sqa-activity-pbo-uploaded');
            });
    }

    /** Verify once more at persistence time: never silently replace after a stale UI. */
    protected function assertPboReplacementApproved(?string $newPath, ?string $oldPath = null): void
    {
        if (! is_string($newPath) || $newPath === $oldPath) { return; }
        $filename = basename($newPath);
        $campaignId = (int) ($this->data['campaign_id'] ?? $this->record?->campaign_id ?? 0);
        $shared = PersistentCampaignPbo::source($campaignId, $this->record?->id);
        if ($shared && $shared->pbo_path === $newPath) { return; } // Link, not replacement.
        if (app(ActivityPboExportService::class)->replacementRequired($filename, $this->record?->id)
            && strcasecmp($this->approvedPboReplacementName ?? '', $filename) !== 0) {
            // FilePond does not always trigger the reactive callback; recover on Save.
            if ($this->isPendingPboPath($newPath)) {
                $this->mountAction('approvePboReplacement', ['filename' => $filename]);
            }
            throw ValidationException::withMessages([
                'data.pbo_path' => 'Ya existe un PBO con este nombre. Confirma su sustitución o cancela la subida.',
            ]);
        }
    }
}
