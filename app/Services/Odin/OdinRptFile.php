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
