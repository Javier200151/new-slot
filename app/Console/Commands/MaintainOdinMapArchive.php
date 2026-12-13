<?php
namespace App\Console\Commands;

use App\Services\Odin\OdinRemoteMaps;
use Illuminate\Console\Command;

final class MaintainOdinMapArchive extends Command
{
    protected $signature='odin:mapas-archivo {--aplicar : Autoriza la limpieza Linux si está habilitada} {--retirar-legado : Compara las capas importadas y staging con copias originales verificadas en Windows}';
    protected $description='Mantiene la caché cartográfica ODIN; por defecto no elimina archivos';
    public function handle(OdinRemoteMaps $maps): int
    {
        if(!OdinRemoteMaps::enabled()){ $this->info('Archivo cartográfico deshabilitado.'); return self::SUCCESS; }
        $apply=(bool)$this->option('aplicar');$maps->warmRecent();
        $rows=$this->option('retirar-legado')?$maps->retireLegacy($apply):$maps->prune($apply);
        $this->table(['Terreno','Capa','Bytes'],$rows);
        if($this->option('retirar-legado')) {
            $free=array_sum(array_column(array_filter($rows,fn($row)=>!str_starts_with($row[1],'Conservar en caché ')),2));
            $this->info(($apply&&config('odin.map_archive_prune_enabled')?'Migración aplicada':'Simulación sin borrar').': '.count($rows).' archivos; '.round($free/1048576,2).' MiB de duplicados retirables.');
        } else $this->info(($apply&&config('odin.map_archive_prune_enabled')?'Eliminados':'Simulación sin borrar').': '.count($rows).' archivos / '.round(array_sum(array_column($rows,2))/1048576,2).' MiB.');
        return self::SUCCESS;
    }
}
