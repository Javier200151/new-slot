<?php

namespace App\Jobs;

use App\Services\Odin\OdinImportService;
use App\Services\Odin\OdinRptParser;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class ProcessOdinImport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;
    public int $timeout = 90;
    public bool $failOnTimeout = true;

    public function __construct(public readonly string $importId)
    {
        $this->timeout = max(90,min(600,(int)config('odin.job_timeout',90)));
        $connection = config('odin.queue_connection') ?: config('queue.default');
        if ($this->timeout > 90 && config('queue.connections.'.$connection.'.driver') === 'database'
            && (int)config('queue.connections.'.$connection.'.retry_after') <= $this->timeout) {
            throw new \RuntimeException('DB_QUEUE_RETRY_AFTER debe superar el timeout ODIN.');
        }
        $this->onQueue(config('odin.queue', 'odin'));
        if (config('odin.queue_connection')) { $this->onConnection(config('odin.queue_connection')); }
    }

    public function handle(OdinImportService $service, OdinRptParser $parser): void
    {
        $service->process($this->importId, $parser);
    }

    public function failed(?\Throwable $exception): void
    {
        DB::table('odin_imports')->where('id', $this->importId)->whereIn('status', ['pendiente', 'procesando'])
            ->update(['status' => 'error', 'messages' => json_encode(['warnings' => ['Procesamiento interrumpido.']]), 'updated_at' => now()]);
    }
}
