<?php

namespace App\Console\Commands;

use App\Jobs\ProcessOdinImport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class RetryOdinImport extends Command
{
    protected $signature = 'odin:reintentar {uuid : ID de importación} {--interrumpida : Recuperar procesamiento interrumpido de más de 30 minutos, solo con el worker detenido}';
    protected $description = 'Reencola una importación ODIN fallida sin borrar el original ni crear otro UUID';

    public function handle(): int
    {
        $id = $this->argument('uuid');
        if (! Str::isUuid($id) || ! Storage::disk('odin')->exists('imports/'.$id.'.rpt')) {
            $this->error('No existe el archivo original de la importación.'); return self::FAILURE;
        }
        $changed = DB::table('odin_imports')->where('id', $id)->where(function ($query): void {
            $query->whereIn('status', ['error', 'pendiente']);
            if ($this->option('interrumpida')) { $query->orWhere(fn ($q) => $q->where('status', 'procesando')->where('updated_at', '<', now()->subMinutes(30))); }
        })->update(['status' => 'pendiente', 'messages' => null, 'updated_at' => now()]);
        if (! $changed) { $this->error('La importación no está en un estado recuperable.'); return self::FAILURE; }
        ProcessOdinImport::dispatch($id);
        $this->info('Importación reencolada. Se conserva el original.');
        return self::SUCCESS;
    }
}
