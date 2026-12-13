<?php

namespace App\Services\Odin;

use DomainException;

final class OdinRptFile
{
    public static function open(string $path)
    {
        $stream = @fopen($path, 'rb');
        if ($stream === false) {
            return false;
        }
        if (fread($stream, 2) === "\x1f\x8b") {
            fclose($stream);

            return @fopen("compress.zlib://$path", 'rb');
        }
        rewind($stream);

        return $stream;
    }

    /** Early strict-policy gate for the already filtered collector upload; full parser validates again. */
    public static function sessionStart(string $path, string $expectedId): array
    {
        $stream = self::open($path);
        if (!is_resource($stream)) { throw new DomainException('No se pudo leer la cabecera ODIN.'); }
        try {
            $read = 0;
            while (($raw = fgets($stream, 1024*1024+2)) !== false) {
                $read += strlen($raw);
                if ($read > 4*1024*1024) { break; }
                $line = rtrim($raw, "\r\n");
                if (preg_match('/"(ODIN .*)"\s*$/D', $line, $wrapped)) { $line = str_replace('""', '"', $wrapped[1]); }
                if (!preg_match('/\bODIN START ([0-9]+(?:-[0-9]+)*) ([\w-]+)(?:\s|$)/D', $line, $m)) { continue; }
                if ($m[1] !== $expectedId) { throw new DomainException('Identificador de sesión ODIN incorrecto.'); }
                $tag = null;
                if (preg_match('/(?:^|\s)launch_id=([0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12})$/iD', $line, $match)) { $tag = strtolower($match[1]); }
                return ['id'=>$m[1], 'world_id'=>$m[2], 'launch_id'=>$tag, 'launch_invalid'=>substr_count($line,'launch_id=') > ($tag===null?0:1)];
            }
            throw new DomainException('No se encontró ODIN START en la cabecera filtrada.');
        } finally { fclose($stream); }
    }

    public static function uploadHash(string $path, int $maxBytes): string
    {
        $stream = fopen($path, 'rb');
        if ($stream === false) {
            throw new DomainException('No se pudo leer el RPT.');
        }
        try {
            $gzip = fread($stream, 2) === "\x1f\x8b";
            rewind($stream);
            if (!$gzip) {
                if (fstat($stream)['size'] > $maxBytes) {
                    throw new DomainException('El RPT supera el límite descomprimido de ODIN.');
                }

                $hash = hash_init('sha256');
                hash_update_stream($hash, $stream);

                return hash_final($hash);
            }

            $decoder = inflate_init(ZLIB_ENCODING_GZIP);
            $hash = hash_init('sha256');
            $expanded = 0;
            $consumed = 0;
            while (($chunk = fread($stream, 8192)) !== false && $chunk !== '') {
                $consumed += strlen($chunk);
                $plain = @inflate_add($decoder, $chunk);
                if ($plain === false) {
                    break;
                }
                $expanded += strlen($plain);
                if ($expanded > $maxBytes) {
                    throw new DomainException('El RPT supera el límite descomprimido de ODIN.');
                }
                hash_update($hash, $plain);
                if (inflate_get_status($decoder) === ZLIB_STREAM_END) {
                    if (inflate_get_read_len($decoder) === $consumed && fgetc($stream) === false) {
                        return hash_final($hash);
                    }
                    break;
                }
            }
            throw new DomainException('El archivo gzip del RPT está incompleto o dañado.');
        } finally {
            fclose($stream);
        }
    }

}
