<?php

namespace App\Services\Odin;

use App\Models\GameMap;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/** Maps from the original viewer: mapa.json and three lossless WebP layers in game metres. */
final class OdinMapAssets
{
    public const PREFIX = 'maps/cartography/';
    public const LAYERS = [
        'orografia' => ['field' => 'odin_orography_path', 'file' => 'orografia.webp', 'label' => 'Orografía'],
        'satellite' => ['field' => 'odin_satellite_path', 'file' => 'satelite.webp', 'label' => 'Satélite · aérea 3D'],
        'relieve' => ['field' => 'odin_relief_path', 'file' => 'relieve.webp', 'label' => 'Relieve'],
    ];
    public const MAX_IMAGE_BYTES = 192 * 1024 * 1024;
    public const MAX_METADATA_BYTES = 64 * 1024;

    public static function validWorld(string $world): bool
    {
        return preg_match('/^[a-z0-9_-]{1,100}$/D', $world) === 1;
    }

    public static function storedPath(?string $path, string $extension): bool
    {
        return $path !== null && preg_match('~\Amaps/cartography/(?:[A-Za-z0-9_-]+/)*[A-Za-z0-9_-]+\.'.preg_quote($extension, '~').'\z~D', $path) === 1;
    }

    /** Read only the original format, never arbitrary executable capas.js. */
    public static function metadata(string $path): array
    {
        if (! is_file($path) || filesize($path) > self::MAX_METADATA_BYTES) {
            throw new InvalidArgumentException('mapa.json no existe o supera 64 KiB.');
        }
        try { $data = json_decode(file_get_contents($path), true, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException $error) { throw new InvalidArgumentException('mapa.json inválido.', 0, $error); }
        return self::definition($data);
    }

    public static function definition(mixed $data): array
    {
        if (! is_array($data)) { throw new InvalidArgumentException('mapa.json inválido.'); }
        $bounds = $data['bounds'] ?? null;
        if (! is_array($bounds)) { throw new InvalidArgumentException('Faltan los límites del terreno.'); }
        $clean = [];
        foreach (['x', 'y', 'width', 'height'] as $name) {
            $n = $bounds[$name] ?? null;
            if ((! is_int($n) && ! is_float($n)) || ! is_finite((float) $n) || abs($n) > 10000000
                || (in_array($name, ['width', 'height'], true) && $n <= 0)) {
                throw new InvalidArgumentException('Límites cartográficos inválidos.');
            }
            $clean[$name] = $n;
        }
        $credit = $data['credit'] ?? '';
        if (! is_string($credit) || strlen($credit) > 2048) { throw new InvalidArgumentException('Crédito cartográfico inválido.'); }
        return ['bounds' => $clean, 'credit' => $credit];
    }

    public static function validateImage(string $path): void
    {
        if (! is_file($path) || filesize($path) > self::MAX_IMAGE_BYTES) {
            throw new InvalidArgumentException('Capa WebP inexistente o demasiado grande.');
        }
        $image = @getimagesize($path);
        if (! $image || $image[2] !== IMAGETYPE_WEBP || $image[0] <= 0 || $image[1] <= 0
            || $image[0] > 32768 || $image[1] > 32768 || $image[0] * $image[1] > 400000000) {
            throw new InvalidArgumentException('Capa WebP inválida.');
        }
    }

    public static function find(string $world): ?GameMap
    {
        if (! self::validWorld($world)) { return null; }
        $map = GameMap::query()->with('platform')->where('odin_world_id', $world)->first();
        return $map && $map->platform?->isArma3() ? $map : null;
    }

    public static function availablePath(?string $path, string $extension): ?string
    {
        return self::storedPath($path, $extension) && Storage::disk('odin')->exists($path) ? $path : null;
    }

    public static function manifest(GameMap $map): array
    {
        $path = self::availablePath($map->odin_metadata_path, 'json');
        if (! $path) { throw new InvalidArgumentException('Faltan los metadatos cartográficos.'); }
        $definition = self::metadata(Storage::disk('odin')->path($path));
        $layers = [];
        foreach (self::LAYERS as $type => $layer) {
            if (self::availablePath($map->{$layer['field']}, 'webp')) {
                $layers[] = ['type' => $type, 'label' => $layer['label'], 'url' => route('odin.maps.layer', [
                    'world' => $map->odin_world_id, 'layer' => $type,
                ], false)];
            }
        }
        return $definition + ['layers' => $layers];
    }
}
