<?php

namespace App\Support;

final class HomepageSectionOrder
{
    public const LABELS = [
        'news' => 'Tablón de anuncios',
        'awards' => 'Clip del Año',
        'instagram' => 'Instagram',
        'photos' => 'Últimas fotos',
        'vods' => 'Últimos VODs',
    ];

    /** Keep each known section once, append missing sections and ignore unknown keys. */
    public static function normalize(mixed $rows): array
    {
        $keys = [];
        foreach (is_array($rows) ? $rows : [] as $row) {
            $key = is_array($row) ? ($row['section'] ?? null) : null;
            if (is_string($key) && isset(self::LABELS[$key]) && ! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }
        foreach (array_keys(self::LABELS) as $key) {
            if (! in_array($key, $keys, true)) {
                $keys[] = $key;
            }
        }
        return array_map(static fn (string $key): array => ['section' => $key], $keys);
    }
}
