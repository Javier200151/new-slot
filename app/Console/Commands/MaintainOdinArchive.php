<?php
namespace App\Console\Commands;
use App\Services\Odin\OdinArchive;
use Illuminate\Console\Command;
final class MaintainOdinArchive extends Command
{
    protected $signature='odin:archivo {--aplicar : Elimina únicamente copias locales verificadas si la limpieza está habilitada}';
    protected $description='Registra objetos de archivo y comprueba la caducidad de caché ODIN';
    public function handle(OdinArchive $archive): int
    {
        if(!OdinArchive::enabled()) return self::SUCCESS;
        $added=$archive->discover(); $archive->warmRecent(); $rows=$archive->prune((bool)$this->option('aplicar'));
        $this->info("Nuevos objetos: $added. ".(($this->option('aplicar')&&config('odin.archive_prune_enabled'))?'Eliminados':'Candidatos (sin borrar)').': '.count($rows));
        $this->table(['ID','Tipo','Bytes'],$rows); return self::SUCCESS;
    }
}
