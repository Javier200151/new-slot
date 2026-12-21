<?php
namespace App\Filament\Resources\StatisticBadges\Pages;

use App\Filament\Resources\StatisticBadges\StatisticBadgeResource;
use App\Services\Statistics\BadgeEvidenceService;
use App\Services\Statistics\BadgeService;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;

class EditStatisticBadge extends EditRecord
{
    protected static string $resource = StatisticBadgeResource::class;

    public ?int $auditUserId = null;

    public function mount(int|string $record): void
    {
        parent::mount($record);
        if ($this->record->metric === 'students_slots' && $this->record->holder_id === null) {
            app(BadgeService::class)->syncMissingStudentHolder();
            $this->record->refresh();
        }
        $this->auditUserId = (int) ($this->record->holder_id ?? 0);
    }

    public function auditUsers(): array
    {
        // Include zero-point members too; otherwise their absence cannot be audited.
        return User::query()->whereNotNull('promo_id')->whereNull('deleted_at')
            ->orderBy('nick')->pluck('nick','id')->map('strval')->all();
    }

    public function auditReport(): array
    {
        abort_unless(StatisticBadgeResource::canViewAny(), 403);
        if (!$this->auditUserId) return [];
        return app(BadgeEvidenceService::class)->report($this->record, (int) $this->auditUserId);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('syncHolder')
                ->label('Recalcular adjudicación')
                ->icon('heroicon-o-arrow-path')
                ->requiresConfirmation()
                ->action(function (): void {
                    abort_unless(StatisticBadgeResource::canViewAny(), 403);
                    app(BadgeService::class)->refresh();
                    $this->record->refresh();
                    if ($this->record->holder_id) $this->auditUserId = (int) $this->record->holder_id;
                    Notification::make()->title('Adjudicación revisada con los datos actuales')->success()->send();
                }),
        ];
    }

    protected function afterSave(): void
    {
        if (!$this->record->is_active) {
            $this->record->forceFill(['holder_id'=>null,'holder_value'=>null])->saveQuietly();
        }
        app(BadgeService::class)->refresh();
        $this->record->refresh();
    }
}
