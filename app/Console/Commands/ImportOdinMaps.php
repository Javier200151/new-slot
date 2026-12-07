<?php

namespace App\Console\Commands;

use App\Models\GameMap;
use App\Services\FileAuditService;
use App\Services\Odin\OdinMapAssets;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class ImportOdinMaps extends Command
{
    protected $signature = 'odin:mapas {directorio : Ruta al directorio original visor/mapa} {--apply : Guardar cambios} {--map=* : Asociación explícita terreno:ID del mapa}';
    protected $description = 'Asocia las capas originales de Odín a los mapas existentes; sin --apply solo muestra coincidencias';

    public function handle(): int
    {
        $directory = realpath($this->argument('directorio'));
        if (! $directory || ! is_dir($directory)) { $this->error('El directorio no existe.'); return self::FAILURE; }
        $overrides = [];
        foreach ($this->option('map') as $pair) {
            if (! preg_match('/^([a-z0-9_-]{1,100}):([1-9][0-9]*)$/D', $pair, $m) || isset($overrides[$m[1]])) {
                $this->error('Usa --map=terreno:ID una sola vez por terreno.'); return self::FAILURE;
            }
            $overrides[$m[1]] = (int) $m[2];
        }
        if (count($overrides) !== count(array_unique($overrides))) {
            $this->error('No se puede asociar más de un terreno al mismo mapa.'); return self::FAILURE;
        }
        $maps = GameMap::query()->with('platform')->get()->filter(fn (GameMap $map) => $map->platform?->isArma3());
        $plans = [];
        $rows = [];
        $issues = 0;
        $seen = [];
        foreach (new \FilesystemIterator($directory, \FilesystemIterator::SKIP_DOTS) as $entry) {
            if (! $entry->isDir() || $entry->isLink()) { continue; }
            $world = $entry->getFilename();
            if (! OdinMapAssets::validWorld($world)) { continue; }
            $seen[$world] = true;
            try {
                $files = [];
                $metadata = null;
                $base = $entry->getPathname();
                // Tanoa in upstream is the special bundled level-3 tile set, already shipped by Squad ALPHA.
                if ($world !== 'tanoa' || is_file($base.'/mapa.json')) {
                    $path = $base.'/mapa.json';
                    if (is_link($path)) { throw new InvalidArgumentException('No se aceptan enlaces simbólicos.'); }
                    $metadata = OdinMapAssets::metadata($path);
                    $files['odin_metadata_path'] = $path;
                    foreach (OdinMapAssets::LAYERS as $layer) {
                        $path = $base.'/'.$layer['file'];
                        if (is_link($path)) { throw new InvalidArgumentException('No se aceptan enlaces simbólicos.'); }
                        OdinMapAssets::validateImage($path);
                        $files[$layer['field']] = $path;
                    }
                } elseif (! is_dir($base.'/3') || ! is_file(public_path('odin/mapa/tanoa/3/0_0.png'))) {
                    throw new InvalidArgumentException('No están disponibles las teselas originales de Tanoa.');
                }
                if (isset($overrides[$world])) {
                    $matches = $maps->where('id', $overrides[$world]);
                } else {
                    $matches = $maps->where('odin_world_id', $world);
                    if ($matches->isEmpty()) {
                        $names = [self::normalize($world)];
                        if ($metadata && $metadata['credit'] !== '') {
                            $names[] = self::normalize(explode('·', $metadata['credit'], 2)[0]);
                        }
                        $matches = $maps->filter(fn ($map) => in_array(self::normalize($map->name), $names, true));
                    }
                }
                if ($matches->count() !== 1) {
                    throw new InvalidArgumentException($matches->isEmpty() ? 'Sin coincidencia. Usa --map=terreno:ID.' : 'Coincidencia ambigua. Usa --map=terreno:ID.');
                }
                $map = $matches->first();
                if ($map->odin_world_id && $map->odin_world_id !== $world) {
                    throw new InvalidArgumentException('El mapa ya tiene asignado otro terreno.');
                }
                if ($maps->contains(fn ($other) => $other->id !== $map->id && $other->odin_world_id === $world)) {
                    throw new InvalidArgumentException('El terreno ya está asociado a otro mapa.');
                }
                $this->checkExisting($map, $files);
                $plans[$world] = ['map' => $map, 'files' => $files];
            } catch (InvalidArgumentException $error) {
                $rows[] = [$world, '—', $error->getMessage()];
                ++$issues;
            }
        }
        foreach (array_diff_key($overrides, $seen) as $world => $id) {
            $rows[] = [$world, $id, 'El directorio no existe.']; ++$issues;
        }
        // Preflight all candidates before copying a single file: no accidental many-to-one associations.
        $counts = array_count_values(array_map(fn ($plan) => $plan['map']->id, $plans));
        foreach ($plans as $world => $plan) {
            $map = $plan['map'];
            $label = $map->id.' · '.$map->name;
            if ($counts[$map->id] > 1) {
                $rows[] = [$world, $label, 'Varios terrenos coinciden con este mapa; se omite.']; ++$issues; continue;
            }
            try {
                if ($this->option('apply')) { $this->store($world, $map->id, $plan['files']); }
                $rows[] = [$world, $label, $this->option('apply') ? 'Asociado' : 'Coincidencia válida'];
            } catch (\Throwable $error) {
                report($error);
                $rows[] = [$world, $label, 'Error al guardar; no se ha sustituido ninguna capa anterior.']; ++$issues;
            }
        }
        $this->table(['Terreno', 'Mapa de Squad ALPHA', 'Resultado'], $rows);
        $this->info(($this->option('apply') ? 'Aplicación' : 'Simulación sin escritura').": $issues incidencias. No se crean mapas ni se sobrescriben capas existentes.");
        return $issues ? self::FAILURE : self::SUCCESS;
    }

    public static function normalize(string $name): string
    {
        return preg_replace('/[^a-z0-9]/', '', strtolower(Str::ascii($name))) ?? '';
    }

    private function checkExisting(GameMap $map, array $files): void
    {
        $disk = Storage::disk('odin');
        foreach ($files as $field => $source) {
            $existing = $map->{$field};
            if (! $existing) { continue; }
            $extension = pathinfo($source, PATHINFO_EXTENSION);
            if (! OdinMapAssets::availablePath($existing, $extension)
                || hash_file('sha256', $disk->path($existing)) !== hash_file('sha256', $source)) {
                throw new InvalidArgumentException('Ya existe una capa distinta en '.$field.'; se omite para no sobrescribir.');
            }
        }
    }

    private function store(string $world, int $mapId, array $files): void
    {
        $disk = Storage::disk('odin');
        $created = [];
        try {
            $map = DB::transaction(function () use ($world, $mapId, $files, $disk, &$created): GameMap {
                $map = GameMap::query()->with('platform')->lockForUpdate()->findOrFail($mapId);
                if (! $map->platform?->isArma3() || ($map->odin_world_id && $map->odin_world_id !== $world)) {
                    throw new InvalidArgumentException('El mapa ha cambiado desde la previsualización.');
                }
                $this->checkExisting($map, $files);
                foreach ($files as $field => $source) {
                    if ($map->{$field}) { continue; }
                    $path = OdinMapAssets::PREFIX.'imports/'.$mapId.'/'.Str::uuid().'.'.pathinfo($source, PATHINFO_EXTENSION);
                    $stream = fopen($source, 'rb');
                    if (! $stream) { throw new \RuntimeException('No se pudo leer la capa.'); }
                    try {
                        $created[$field] = $path;
                        if (! $disk->put($path, $stream)) { throw new \RuntimeException('No se pudo guardar la capa.'); }
                    } finally { fclose($stream); }
                    $map->{$field} = $path;
                }
                $map->odin_world_id = $world;
                $map->save();
                return $map;
            });
        } catch (\Throwable $error) {
            foreach ($created as $path) { $disk->delete($path); }
            throw $error;
        }
        foreach ($created as $field => $path) {
            app(FileAuditService::class)->uploaded(basename($files[$field]), 'odin', $path, $map, $field);
        }
    }
}
