<?php

namespace App\Console\Commands;

use App\Services\AutoFinalizeEventsService;
use Illuminate\Console\Command;
use Throwable;

final class AutoFinalizeEvents extends Command
{
    protected $signature = 'events:auto-finalize {--dry-run : Mostrar cuántos eventos se cerrarían sin modificarlos}';

    protected $description = 'Finaliza automáticamente eventos ACTIVO 48 horas después de su inicio.';

    public function handle(AutoFinalizeEventsService $service): int
    {
        try {
            $counts = $service->run((bool) $this->option('dry-run'));
        } catch (Throwable $exception) {
            report($exception);
            $this->error('No se pudo completar el cierre automático. Revisa el log de Laravel.');
            return self::FAILURE;
        }

        if ($this->option('dry-run')) {
            $this->info("Simulación: {$counts['pending']} eventos ACTIVO cumplen las 48 horas; no se ha modificado ninguno.");
        } else {
            $this->info("Eventos finalizados: {$counts['finalized']} · Errores: {$counts['errors']}");
        }

        return $counts['errors'] === 0 ? self::SUCCESS : self::FAILURE;
    }
}
