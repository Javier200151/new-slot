<?php
namespace App\Console\Commands;
use App\Services\Statistics\BadgeService;
use App\Services\Statistics\OdinStatisticsStore;
use Illuminate\Console\Command;
class RefreshCommunityStatistics extends Command
{
    protected $signature='estadisticas:actualizar {--limit=3 : Máximo de revisiones locales por ejecución} {--sin-restaurar : No solicitar archivos históricos}';
    protected $description='Actualiza métricas históricas de ODIN e insignias dinámicas';
    public function handle(OdinStatisticsStore $odin,BadgeService $badges): int
    {
        $out=$odin->run(max(1,min(20,(int)$this->option('limit'))),!$this->option('sin-restaurar'));
        $count=$badges->refresh();
        $this->info("ODIN: {$out['processed']} procesadas, {$out['requested']} solicitadas, {$out['failed']} errores. Insignias actualizadas: {$count}.");
        return $out['failed']?self::FAILURE:self::SUCCESS;
    }
}
