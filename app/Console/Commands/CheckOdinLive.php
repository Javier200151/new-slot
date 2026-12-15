<?php

namespace App\Console\Commands;

use App\Services\Odin\OdinLiveMonitor;
use App\Services\MissionControl\MissionControlClient;
use Illuminate\Console\Command;

final class CheckOdinLive extends Command
{
    protected $signature = 'odin:estado-directo {--diagnostico : Mostrar identidad del servidor y nombres de fuentes RPT, sin contenido ni credenciales}';
    protected $description = 'Comprueba la telemetría real del RPT de Operativos, sin enviar Telegram ni ejecutar órdenes';

    public function handle(OdinLiveMonitor $monitor, MissionControlClient $client): int
    {
        if ($this->option('diagnostico')) {
            try {
                $health = $client->health();
                $this->line('Modo: '.(string) ($health['modo'] ?? 'desconocido'));
                foreach ($client->servers() as $row) {
                    if (!is_array($row) || ($row['id'] ?? null) !== 'operativos') { continue; }
                    $this->table(['Campo','Valor'], [
                        ['Estado', (string) ($row['estado'] ?? '')], ['Desde', (string) ($row['desde'] ?? '')],
                        ['Evento ID', (int) ($row['mision']['evento']['id'] ?? 0)],
                        ['Actividad ID', (int) ($row['mision']['actividad']['id'] ?? 0)],
                        ['Campaña ID', (int) ($row['mision']['campana']['id'] ?? 0)],
                        ['PBO', (string) ($row['mision']['pbo'] ?? '')],
                    ]);
                }
                $catalog = $client->logs('operativos');
                $sources = [];
                foreach (($catalog['fuentes'] ?? $catalog['sources'] ?? []) as $group) {
                    if (is_array($group)) { $sources[] = $group['id'] ?? $group['clave'] ?? $group['fuente'] ?? $group['codigo'] ?? null; }
                }
                foreach (($catalog['archivos'] ?? $catalog['logs'] ?? (array_is_list($catalog) ? $catalog : [])) as $row) {
                    if (!is_array($row)) { continue; }
                    $source = $row['fuente'] ?? $row['source'] ?? null;
                    $sources[] = is_array($source) ? ($source['id'] ?? $source['clave'] ?? null) : $source;
                }
                $sources = array_unique(array_filter($sources, fn ($v) => is_string($v) && preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D',$v)));
                $this->line('Fuentes RPT: '.implode(', ', $sources));
                $this->line('Fuente principal configurada: '.config('odin.monitor_log_source','server'));
            } catch (\Throwable $e) { $this->error('No se pudo consultar la identidad o las fuentes ('.get_class($e).').'); return self::FAILURE; }
        }
        try { $result = $monitor->inspect(false); }
        catch (\Throwable $e) { $this->error('No se pudo consultar Mission Control ('.get_class($e).').'); return self::FAILURE; }
        if (!$result) { $this->warn('ODIN no configurado, Operativos sin arrancar o identidad del proceso sin verificar.'); return self::FAILURE; }
        $this->table(['Campo','Valor'], [
            ['Evento', $result['event_name']], ['Inicio UTC',$result['started']->toIso8601String()],
            ['Tiempo en marcha (segundos)', $result['uptime']], ['Jugadores', $result['players'] ?? 'desconocido'],
            ['Política esperada', $result['expected'] === null ? 'desconocida' : ($result['expected'] ? 'record' : 'skip')],
            ['Launch ID', $result['launch_id'] ?? 'sin autorización'], ['RPT', $result['rpt'] ?? 'sin verificar'],
            ['Sesión', $result['telemetry']['session'] ?? 'sin verificar'], ['Última muestra (segundos)', $result['telemetry']['age'] ?? 'sin verificar'],
            ['Estado', $result['status']],
        ]);
        $this->line($result['message']);
        return in_array($result['status'], ['recording','disabled','waiting'], true) ? self::SUCCESS : self::FAILURE;
    }
}
