<?php

namespace App\Services\Odin;

final class OdinReplayMode
{
    public static function normalize(mixed $mode): string
    {
        return $mode === 'global' ? 'global' : 'tactical';
    }

    /**
     * Raw ODIN GLOBAL samples must never reach Tactical viewers, even if somebody
     * opens the content URL directly or saves the portable HTML replay.
     * The old CONTACTS / PLAYER / EVENT channels remain byte-for-byte identical.
     * @param resource $stream
     */
    public static function stream($stream, mixed $mode): void
    {
        if (self::normalize($mode) === 'global') {
            fpassthru($stream);
            return;
        }
        while (($line = fgets($stream)) !== false) {
            if (str_contains($line, 'ODIN GLOBAL ')) { continue; }
            echo $line;
        }
    }
}
