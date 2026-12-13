<?php

namespace App\Services\Odin;

use App\Models\GameMap;
use App\Services\FileAuditService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

/** Shared original-cartography import for Artisan and Filament. */
final class OdinMapImport
{
    public const FIELDS = [
        'odin_world_id', 'odin_metadata_path', 'odin_orography_path',
        'odin_satellite_path', 'odin_relief_path',
    ];

    public static function isEmpty(GameMap $map): bool
    {
        foreach (self::FIELDS as $field) {
            if (filled($map->{$field})) { return false; }
        }
        return true;
    }

    public function canAssociate(GameMap $map): bool
    {
        return $map->exists && $map->platform?->isArma3() && self::isEmpty($map);
    }

    private function stagingRoot(): string
    {
        return (string) config('odin.map_staging_directory', storage_path('app/odin-map-staging'));
    }

    /** Only the configured server-side staging directory; never a client-supplied path. */
    public function available(): array
    {
        $root = realpath($this->stagingRoot());
        $used = array_fill_keys(GameMap::query()->whereNotNull('odin_world_id')->pluck('odin_world_id')->all(), true);
        $options = [];
        if ($root && is_dir($root) && is_readable($root)) foreach (new \FilesystemIterator($root, \FilesystemIterator::SKIP_DOTS) as $entry) {
            $world = $entry->getFilename();
            if (! $entry->isDir() || $entry->isLink() || ! OdinMapAssets::validWorld($world) || isset($used[$world])) { continue; }
            try {
                [, $metadata] = $this->source($root, $world);
                $credit = $metadata['credit'] ?? '';
                $name = trim(explode('·', $credit, 2)[0]);
                $options[$world] = $name !== '' ? $world.' — '.$name : $world;
            } catch (InvalidArgumentException) {
                // Invalid or incomplete original layers are not offered for selection.
            }
        }
        if (OdinRemoteMaps::enabled()) {
            foreach (OdinRemoteMaps::terrains()->where('available',true)->get() as $terrain) {
                if(isset($used[$terrain->world])) continue;
                $name=trim(explode('·',json_decode($terrain->definition,true)['credit']??'',2)[0]);
                $options[$terrain->world]=$terrain->world.($name!==''?' — '.$name:'').' (Windows)';
            }
        }
        ksort($options, SORT_NATURAL | SORT_FLAG_CASE);
        return $options;
    }

    public function associate(GameMap $map, string $world): void
    {
        if (! $this->canAssociate($map)) {
            throw new InvalidArgumentException('El mapa no admite una asociación nueva o ya tiene cartografía propia.');
        }
        if (! array_key_exists($world, $this->available())) {
            throw new InvalidArgumentException('El terreno ya no está disponible. Actualiza la lista.');
        }
        if(OdinRemoteMaps::enabled() && OdinRemoteMaps::terrains()->where('world',$world)->where('available',true)->exists()){
            $this->store($world,(int)$map->id,[],true);
            return;
        }
        [$files] = $this->source($this->stagingRoot(), $world);
        $this->store($world, (int) $map->id, $files, true);
    }

    public function source(string $root, string $world): array
    {
        if (! OdinMapAssets::validWorld($world)) { throw new InvalidArgumentException('Identificador de terreno inválido.'); }
        $directory = realpath($root);
        $base = $directory ? $directory.DIRECTORY_SEPARATOR.$world : '';
        if (! $directory || ! is_dir($base) || is_link($base) || realpath($base) !== $base) {
            throw new InvalidArgumentException('El directorio del terreno no existe o no es válido.');
        }
        $files = [];
        $metadata = null;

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
        return [$files, $metadata];
    }

    public function checkExisting(GameMap $map, array $files): void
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

    public function store(string $world, int $mapId, array $files, bool $requireEmpty = false): void
    {
        $disk = Storage::disk('odin');
        $created = [];
        try {
            $map = DB::transaction(function () use ($world, $mapId, $files, $disk, &$created, $requireEmpty): GameMap {
                $map = GameMap::query()->with('platform')->lockForUpdate()->findOrFail($mapId);
                if (! $map->platform?->isArma3() || ($map->odin_world_id && $map->odin_world_id !== $world)) {
                    throw new InvalidArgumentException('El mapa ha cambiado desde la previsualización.');
                }
                if ($requireEmpty && ! self::isEmpty($map)) {
                    throw new InvalidArgumentException('El mapa ya tiene cartografía propia o un terreno asignado.');
                }
                if (GameMap::query()->where('odin_world_id', $world)->where('id', '!=', $mapId)->exists()) {
                    throw new InvalidArgumentException('El terreno ya está asociado a otro mapa.');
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
