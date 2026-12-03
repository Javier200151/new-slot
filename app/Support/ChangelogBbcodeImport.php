<?php

namespace App\Support;

use InvalidArgumentException;

final class ChangelogBbcodeImport
{
    public static function parse(string $text): array
    {
        if (strlen($text) > 131072 || ! mb_check_encoding($text, 'UTF-8')) {
            throw new InvalidArgumentException('El archivo debe ser UTF-8 y no superar 128 KB.');
        }
        $text = trim(preg_replace('/^\xEF\xBB\xBF/', '', $text));
        if (! preg_match('~\A\[version\]([^\r\n\[\]]+)\[/version\]\s*~i', $text, $versionMatch)) {
            throw new InvalidArgumentException('Falta el bloque [version].');
        }
        $version = trim($versionMatch[1]);
        if ($version === '' || mb_strlen($version) > 80) {
            throw new InvalidArgumentException('Versión no válida.');
        }
        $remaining = substr($text, strlen($versionMatch[0]));
        $blocks = [];
        while (trim($remaining) !== '') {
            if (! preg_match('~\A\s*\[change=(frontend|filament):(new|improvement|fix)\](.*?)\[/change\]\s*~is', $remaining, $match)) {
                throw new InvalidArgumentException('Bloque de cambio inválido. Revisa las seis secciones.');
            }
            $area = strtolower($match[1]);
            $type = strtolower($match[2]);
            $key = $area.':'.$type;
            $description = trim($match[3]);
            if (isset($blocks[$key]) || mb_strlen($description) > 6000 || preg_match('~\[/?change(?:[=\]])~i', $description)) {
                throw new InvalidArgumentException('Bloque duplicado, anidado o superior a 6000 caracteres: '.$key);
            }
            $blocks[$key] = ['area' => $area, 'type' => $type, 'description' => $description, 'url' => ''];
            $remaining = substr($remaining, strlen($match[0]));
        }
        if (count($blocks) !== 6) {
            throw new InvalidArgumentException('El archivo debe incluir exactamente los seis bloques.');
        }
        $changes = [];
        foreach (['frontend', 'filament'] as $area) {
            foreach (['new', 'improvement', 'fix'] as $type) {
                $block = $blocks[$area.':'.$type];
                if ($block['description'] !== '') {
                    $changes[] = $block;
                }
            }
        }
        if ($changes === []) {
            throw new InvalidArgumentException('El changelog no contiene cambios.');
        }
        return ['version' => $version, 'changes' => $changes];
    }

    public static function replace(array $existing, array $imported): array
    {
        return array_values(array_merge($imported, array_filter($existing,
            fn (array $row): bool => ! in_array($row['area'] ?? null, ['frontend', 'filament'], true)
        )));
    }
}
