<?php

namespace App\Jobs;

use App\Services\Odin\OdinGlobalIntegrity;
use App\Services\Statistics\BadgeService;
use App\Services\Statistics\OdinStatisticsStore;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class RunOdinMaintenance implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;
    public int $timeout = 90;
    public bool $failOnTimeout = true;

    public function __construct(public readonly string $runId)
    {
        $this->timeout = max(90, min(600, (int)config('odin.job_timeout', 90)));
        $connection = config('odin.queue_connection') ?: config('queue.default');
        if ($this->timeout > 90 && config('queue.connections.'.$connection.'.driver') === 'database'
            && (int)config('queue.connections.'.$connection.'.retry_after') <= $this->timeout) {
            throw new \RuntimeException('DB_QUEUE_RETRY_AFTER debe superar el timeout ODIN.');
        }
        $this->onQueue(config('odin.queue', 'odin'));
        if (config('odin.queue_connection')) $this->onConnection(config('odin.queue_connection'));
    }

    public function handle(OdinGlobalIntegrity $auditor, OdinStatisticsStore $stats, BadgeService $badges): void
    {
        $row = DB::table('odin_maintenance_runs')->where('id', $this->runId)->first();
        if (!$row || $row->status !== 'pendiente') return;
        $lock = Cache::lock('odin:admin-maintenance:'.$row->kind.':'.($row->recording_id ?: 'general'), $this->timeout + 60);
        if (!$lock->get()) {
            DB::table('odin_maintenance_runs')->where('id', $this->runId)
                ->update(['status' => 'omitido', 'result' => 'Ya existe otra ejecución en marcha.', 'updated_at' => now()]);
            return;
        }
        try {
            $updated = DB::table('odin_maintenance_runs')->where('id', $this->runId)
                ->where('status', 'pendiente')->update(['status' => 'procesando', 'updated_at' => now()]);
            if (!$updated) return;
            if ($row->kind === 'global') {
                $out = $auditor->run(10);
            } elseif ($row->kind === 'estadisticas') {
                // Same documented command as the SSH fallback; executed by a queue worker.
                $code = Artisan::call('estadisticas:actualizar', ['--limit' => 3, '--sin-restaurar' => true]);
                $out = ['exit_code' => $code, 'output' => trim(Artisan::output())];
                if ($code !== 0) throw new \RuntimeException('El comando de estadísticas ha devuelto un error.');
            } elseif ($row->kind === 'grabacion' && $row->recording_id) {
                $out = $stats->run(1, false, $row->recording_id, true);
                if ($out['failed'] || !$out['processed']) {
                    throw new \RuntimeException('No se pudo recalcular esta grabación; comprueba su revisión y su asociación al evento.');
                }
                $out['badges_updated'] = $badges->refresh();
            } else {
                throw new \RuntimeException('Acción ODIN no admitida.');
            }
            DB::table('odin_maintenance_runs')->where('id', $this->runId)->update([
                'status' => 'completado', 'result' => json_encode($out, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            DB::table('odin_maintenance_runs')->where('id', $this->runId)->update([
                'status' => 'error', 'result' => mb_substr($e->getMessage(), 0, 1000), 'updated_at' => now(),
            ]);
            throw $e;
        } finally { $lock->release(); }
    }

    public function failed(?Throwable $e): void
    {
        DB::table('odin_maintenance_runs')->where('id', $this->runId)->whereIn('status', ['pendiente', 'procesando'])
            ->update(['status' => 'error', 'result' => 'Interrumpida: '.mb_substr($e?->getMessage() ?? 'sin detalle', 0, 900), 'updated_at' => now()]);
    }
}
