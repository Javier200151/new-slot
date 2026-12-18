<?php

namespace App\Console\Commands;

use App\Services\Diagnostics\BladeSyntaxChecker;
use Illuminate\Console\Command;

final class CheckBladeSyntax extends Command
{
    protected $signature = 'vistas:verificar';

    protected $description = 'Comprueba la sintaxis PHP de todas las vistas Blade de la aplicación sin renderizarlas';

    public function handle(BladeSyntaxChecker $checker): int
    {
        $result = $checker->check(resource_path('views'));

        foreach ($result['errors'] as $path => $message) {
            $this->error($path.': '.$message);
        }

        $count = $result['checked'];
        $errors = count($result['errors']);
        $this->line("Vistas Blade comprobadas: {$count}. Errores: {$errors}.");

        if ($count === 0) {
            $this->error('No se han encontrado vistas Blade.');

            return self::FAILURE;
        }

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }
}
