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

    public int $tries = 1;
    public int $timeout = 90;

    public function __construct(public readonly string $importId) {}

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
