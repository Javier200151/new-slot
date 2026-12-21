<?php
namespace App\Filament\Resources\StatisticBadges\Pages;

use App\Filament\Resources\StatisticBadges\StatisticBadgeResource;
use App\Services\Statistics\BadgeEvidenceService;
use App\Services\Statistics\BadgeService;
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
        $this->resetAuditSelection();
    }

    public function auditUsers(): array
    {
        abort_unless(StatisticBadgeResource::canViewAny(), 403);
        return app(BadgeEvidenceService::class)->auditUsers($this->record);
    }

    private function resetAuditSelection(): void
    {
        $users = $this->auditUsers();
        $holder = $this->record->holder_id;
        $this->auditUserId = $holder && isset($users[$holder]) ? (int) $holder : null;
    }

    public function auditReport(): array
    {
        abort_unless(StatisticBadgeResource::canViewAny(), 403);
        if (!$this->auditUserId || !isset($this->auditUsers()[$this->auditUserId])) return [];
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
                    $this->resetAuditSelection();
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
        if (!isset($this->auditUsers()[$this->auditUserId])) $this->resetAuditSelection();
    }
}
