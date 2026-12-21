<?php

namespace App\Console\Commands;

use App\Services\Odin\OdinGlobalIntegrity;
use Illuminate\Console\Command;

final class AuditOdinGlobal extends Command
{
    protected $signature = 'odin:verificar-global {--limit=3 : Máximo de importaciones a verificar en esta ejecución}';
    protected $description = 'Comprueba GLOBAL contra el RPT original y reencola únicamente recuperaciones verificadas';

    public function handle(OdinGlobalIntegrity $auditor): int
    {
        $result = $auditor->run(max(1, min(10, (int)$this->option('limit'))));
        $this->info(json_encode($result, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
        return $result['errors'] ? self::FAILURE : self::SUCCESS;
    }
}
