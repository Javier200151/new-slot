<?php

namespace App\Console\Commands;

use App\Services\InstagramTokenManager;
use Illuminate\Console\Command;
use Throwable;

class RefreshInstagramToken extends Command
{
    protected $signature = 'instagram:refresh-token {--force : Intentar renovación aunque no hayan transcurrido 30 días}';
    protected $description = 'Renueva de forma segura el token de Instagram cada 30 días';

    public function handle(InstagramTokenManager $manager): int
    {
        try {
            $renewed = $this->option('force') ? (bool) $manager->refresh() : $manager->refreshIfDue();
            $this->info($renewed ? 'Instagram: renovación correcta.' : 'Instagram: no corresponde renovar todavía o falta token.');
            return self::SUCCESS;
        } catch (Throwable $e) {
            $this->error('Instagram: renovación fallida. Comprueba Filament y los logs; nunca se muestra el token.');
            return self::FAILURE;
        }
    }
}
