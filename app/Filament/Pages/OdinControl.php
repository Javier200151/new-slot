<?php

namespace App\Filament\Pages;

use App\Jobs\RunOdinMaintenance;
use App\Services\Statistics\OdinMetricExtractor;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use UnitEnum;

final class OdinControl extends Page
{
    protected static string|UnitEnum|null $navigationGroup = 'ODIN y estadísticas';
    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-chart-bar-square';
    protected static ?string $navigationLabel = 'ODIN — Estadísticas y salud';
    protected static ?string $title = 'ODIN — Grabaciones, GLOBAL y estadísticas';
    protected static ?string $slug = 'odin-control';
    protected string $view = 'filament.pages.odin-control';

    public static function canAccess(): bool
    {
        return (bool)(config('odin.enabled') && auth()->user()?->hasRole('admin'));
    }

    public function mount(): void { abort_unless(self::canAccess(), 403); }

    private function queueAction(string $kind, ?string $recordingId = null): void
    {
        abort_unless(self::canAccess(), 403);
        if ($recordingId !== null) {
            abort_unless(Str::isUuid($recordingId) && DB::table('odin_recordings')
                ->where('id', $recordingId)->exists(), 404);
        }
        if (DB::table('odin_maintenance_runs')->where('kind', $kind)->where('recording_id', $recordingId)
            ->whereIn('status', ['pendiente', 'procesando'])->exists()) {
            Notification::make()->title('Esta operación ya está pendiente o ejecutándose.')->warning()->send();
            return;
        }
        $id = (string)Str::uuid();
        DB::table('odin_maintenance_runs')->insert([
            'id' => $id, 'kind' => $kind, 'recording_id' => $recordingId,
            'requested_by' => auth()->id(), 'status' => 'pendiente',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app(\App\Services\AuditLogger::class)->action('odin_maintenance_requested', [
            'run_id' => $id, 'kind' => $kind, 'recording_id' => $recordingId,
        ]);
        RunOdinMaintenance::dispatch($id);
        Notification::make()->title('Trabajo ODIN enviado a la cola. Comprueba el resultado aquí.')->success()->send();
    }

    public function verifyGlobal(): void { $this->queueAction('global'); }
    public function updateStatistics(): void { $this->queueAction('estadisticas'); }
    public function updateRecording(string $id): void { $this->queueAction('grabacion', $id); }

    public function overview(): array
    {
        abort_unless(self::canAccess(), 403);
        if (!Schema::hasTable('odin_global_checks') || !Schema::hasTable('odin_maintenance_runs')) {
            return ['ready' => false];
        }
        $rows = DB::table('odin_recordings as r')
            ->join('odin_revisions as v', 'v.id', '=', 'r.current_revision_id')
            ->join('odin_imports as i', 'i.id', '=', 'v.import_id')
            ->leftJoin('odin_global_checks as g', 'g.import_id', '=', 'i.id')
            ->leftJoin('odin_statistics_sessions as s', 's.recording_id', '=', 'r.id')
            ->select('r.id as recording_id', 'r.odin_session_id', 'r.operation_id',
                'v.id as revision_id', 'v.title', 'v.started_at', 'v.status as revision_status',
                'i.status as import_status', 'i.id as import_id',
                'g.status as global_status', 'g.source_global', 'g.published_global',
                'g.attempts', 'g.detail', 's.revision_id as stat_revision', 's.algorithm as stat_algorithm')
            ->orderByDesc('v.started_at')->limit(30)->get();
        return [
            'ready' => true, 'rows' => $rows,
            'statistics_version' => OdinMetricExtractor::VERSION,
            'runs' => DB::table('odin_maintenance_runs')->orderByDesc('created_at')->limit(12)->get(),
            'stat_sessions' => DB::table('odin_statistics_sessions')->count(),
            'stat_players' => DB::table('odin_statistics_players')->count(),
            'import_errors' => DB::table('odin_imports')->where('status', 'error')->orderByDesc('created_at')->limit(10)->get(),
            'counts' => DB::table('odin_global_checks')->selectRaw('status, count(*) as total')
                ->groupBy('status')->pluck('total', 'status')->all(),
        ];
    }
}
