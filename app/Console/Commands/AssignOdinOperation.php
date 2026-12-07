<?php

namespace App\Console\Commands;

use App\Models\Platform;
use App\Services\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class AssignOdinOperation extends Command
{
    protected $signature = 'odin:operativo {uuid : UUID web} {operativo : ID del operativo de Squad ALPHA}';
    protected $description = 'Asocia una grabación de ODIN con su operativo de Squad ALPHA';

    public function handle(): int
    {
        $id = $this->argument('uuid');
        $operation = filter_var($this->argument('operativo'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $platforms = Platform::query()->get(['id', 'name'])->filter(fn ($p) => $p->isArma3())->pluck('id');
        if (! Str::isUuid($id) || $operation === false || ! DB::table('events as e')->join('activities as a', 'a.id', '=', 'e.activity_id')
            ->where('e.id', $operation)->whereNull('e.deleted_at')->whereNull('a.deleted_at')->whereIn('a.platform_id', $platforms)->exists()) {
            $this->error('Indica un UUID válido y un operativo existente de Arma 3.'); return self::FAILURE;
        }
        $changed = DB::transaction(function () use ($id, $operation) {
            $row = DB::table('odin_recordings')->where('id', $id)->lockForUpdate()->first();
            if (! $row) { return false; }
            DB::table('odin_recordings')->where('id', $id)->update(['operation_id' => $operation, 'updated_at' => now()]);
            return true;
        });
        if (! $changed) { $this->error('No existe la grabación.'); return self::FAILURE; }
        app(AuditLogger::class)->action('odin_operation_assigned', ['recording_id' => $id, 'operation_id' => $operation]);
        $this->info('Operativo asociado. Se mantiene el UUID de la grabación.');
        return self::SUCCESS;
    }
}
