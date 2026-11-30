<?php

namespace App\Support;

use App\Models\Addon;
use InvalidArgumentException;
use JsonException;

final class ActivityAddonsJson
{
    public static function decode(string $json): array
    {
        if (strlen($json) > 262144) {
            throw new InvalidArgumentException('El JSON supera el tamaño máximo de 256 KB.');
        }
        try {
            $value = json_decode($json, false, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new InvalidArgumentException('El JSON no es válido.');
        }
        if ($value instanceof \stdClass) {
            $value = $value->addons ?? null;
        }
        if (! is_array($value) || ! array_is_list($value) || count($value) > 2000) {
            throw new InvalidArgumentException('El JSON debe contener una lista de nombres de addons.');
        }
        $names = [];
        foreach ($value as $name) {
            if (! is_string($name) || trim($name) === '' || mb_strlen($name) > 255) {
                throw new InvalidArgumentException('Cada addon debe ser un nombre de texto válido.');
            }
            $name = trim($name);
            $names[mb_strtolower($name)] ??= $name;
        }
        return array_values($names);
    }

    public static function matchNames(array $names, iterable $catalog): array
    {
        $index = [];
        foreach ($catalog as $id => $name) {
            $index[mb_strtolower(trim($name))][] = (string) $id;
        }
        $ids = [];
        $missing = [];
        foreach ($names as $name) {
            $matches = $index[mb_strtolower($name)] ?? [];
            if (count($matches) !== 1) {
                $missing[] = $name;
                continue;
            }
            $ids[] = $matches[0];
        }
        return ['ids' => array_values(array_unique($ids)), 'missing' => $missing];
    }

    public static function import(string $json): array
    {
        $names = self::decode($json);
        return self::matchNames($names, Addon::query()->where('active', true)->pluck('name', 'id'));
    }

    public static function encode(array $names): string
    {
        return json_encode(array_values($names), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public static function export(array $ids): string
    {
        return self::encode(Addon::query()->where('active', true)->whereIn('id', $ids)->orderBy('name')->pluck('name')->all());
    }
}
