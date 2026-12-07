<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Odin\OdinCatalog;
use App\Services\Odin\OdinPublicationService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

final class ApproveOdinReplay extends Command
{
    protected $signature = 'odin:aprobar {uuid : UUID web} {rpt : Copia revisada para publicar} {--titulo= : Título público} {--usuario= : ID de usuario autorizado que aprueba la copia}';
    protected $description = 'Aprueba una copia revisada de una grabación para crear enlaces públicos';

    public function handle(OdinCatalog $catalog, OdinPublicationService $service): int
    {
        $id = $this->argument('uuid');
        $title = trim((string) $this->option('titulo'));
        $user = User::find($this->option('usuario'));
        if (! Str::isUuid($id) || ! $user || $title === '' || mb_strlen($title) > 255
            || ! config('odin.publication_enabled') || ! OdinCatalog::canView($user) || ! OdinCatalog::permitted($user, 'import')) {
            $this->error('Indica UUID, título, usuario autorizado y activa la publicación.'); return self::FAILURE;
        }
        $row = $catalog->query($user)->where('r.id', $id)->first();
        if (! $row) { $this->error('Grabación no disponible.'); return self::FAILURE; }
        try { $service->approve($row, $this->argument('rpt'), $title, $user->id); }
        catch (\DomainException|\InvalidArgumentException $error) { $this->error($error->getMessage()); return self::FAILURE; }
        $this->info('Copia aprobada. Ya se puede crear un enlace desde el visor.');
        return self::SUCCESS;
    }
}
