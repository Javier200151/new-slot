<?php
namespace App\Services\Statistics;

use InvalidArgumentException;

final class OdinPayload
{
    public static function decode(string $payload): array
    {
        $offset=0;
        $data=self::value($payload,$offset);
        if (!is_array($data) || trim(substr($payload,$offset))!=='') throw new InvalidArgumentException('ODIN payload inválido');
        return $data;
    }

    private static function value(string $text, int &$i, int $depth = 0): mixed
    {
        if ($depth > 32) { throw new InvalidArgumentException('Anidación excesiva'); }
        self::space($text, $i);
        $c = $text[$i] ?? '';
        if ($c === '[') {
            ++$i;
            $out = [];
            self::space($text, $i);
            if (($text[$i] ?? '') === ']') { ++$i; return $out; }
            while (true) {
                $out[] = self::value($text, $i, $depth + 1);
                self::space($text, $i);
                $end = $text[$i++] ?? '';
                if ($end === ']') { return $out; }
                if ($end !== ',') { throw new InvalidArgumentException('Array incompleto'); }
            }
        }
        if ($c === '"') {
            ++$i;
            $out = '';
            while ($i < strlen($text)) {
                $char = $text[$i++];
                if ($char !== '"') { $out .= $char; continue; }
                if (($text[$i] ?? '') === '"') { $out .= '"'; ++$i; continue; }
                return $out;
            }
            throw new InvalidArgumentException('Cadena incompleta');
        }
        if (! preg_match('/\G(?:true|false|null|[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?)/i', $text, $m, 0, $i)) {
            throw new InvalidArgumentException('Valor no reconocido');
        }
        $i += strlen($m[0]);
        return match (strtolower($m[0])) {
            'true' => true, 'false' => false, 'null' => null, default => (float) $m[0],
        };
    }

    private static function space(string $text, int &$i): void
    {
        while (isset($text[$i]) && ctype_space($text[$i])) { ++$i; }
    }

}
