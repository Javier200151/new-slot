<?php

namespace App\Services\Odin;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/** Extract only ODIN records, preserving diag_log quoting and order. */
final class OdinRptParser
{
    public const MAX_BYTES = 1024 * 1024 * 1024;
    public const INLINE_MAX_BYTES = 128 * 1024 * 1024;
    private const KNOWN_KINDS = ['START', 'PLAYER', 'END', 'DETAIL', 'EVENT', 'CONTACTS', 'MEDICAL', 'VEHICLE', 'GLOBAL'];

    public function parse(string $source, string $fallback = 'Evento ODIN'): array
    {
        if (strlen($source) > self::INLINE_MAX_BYTES) {
            throw new InvalidArgumentException('El RPT supera el límite.');
        }
        $stream = fopen('php://temp', 'w+b');
        try {
            fwrite($stream, $source);
            rewind($stream);
            return $this->parseStream($stream, $fallback);
        } finally { fclose($stream); }
    }

    /** Read incrementally; preserve the canonical record format of existing revisions. */
    public function parseStream($stream, string $fallback = 'Evento ODIN', ?string $expectedId = null, int $maxBytes = self::INLINE_MAX_BYTES, ?string $spoolDirectory = null): array
    {
        $sessions = [];
        $missionName = null;
        $missionFile = null;
        $skipped = 0;
        $globalSeen = 0;
        $globalAccepted = 0;
        $globalRejected = 0;
        $unknownKinds = [];
        $bytes = 0;
        while (($raw = fgets($stream, 1024 * 1024 + 2)) !== false) {
            $bytes += strlen($raw);
            if ($bytes > $maxBytes) { throw new InvalidArgumentException('El RPT supera el límite descomprimido.'); }
            if (! str_ends_with($raw, "\n") && ! feof($stream)) {
                // Do not interpret partial oversized records as separate records.
                do {
                    $rest = fgets($stream, 1024 * 1024 + 2);
                    if ($rest === false) { break; }
                    $bytes += strlen($rest);
                    if ($bytes > $maxBytes) { throw new InvalidArgumentException('El RPT supera el límite descomprimido.'); }
                } while (! str_ends_with($rest, "\n") && ! feof($stream));
                ++$skipped;
                if (str_contains($raw, 'ODIN GLOBAL ')) { ++$globalSeen; ++$globalRejected; }
                continue;
            }
            if (! preg_match('//u', $raw)) { $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252'); }
            $line = rtrim($raw, "\r\n");
            if (preg_match('/(?:^|\s)Mission (name|file):\s*(.+?)\s*$/i', $line, $m)) {
                if (strtolower($m[1]) === 'file') { $missionFile = $m[2]; $missionName = null; }
                else { $missionName = $m[2]; }
            }
            if (preg_match('/"(ODIN .*)"\s*$/D', $line, $wrapped)) {
                $message = str_replace('""', '"', $wrapped[1]);
            } else {
                $message = $line;
            }
            if (! preg_match('/\bODIN ([A-Z][A-Z0-9_]{0,31}) ([0-9]+(?:-[0-9]+)*) (.*)$/D', $message, $m)) {
                continue;
            }
            [, $kind, $id, $payload] = $m;
            if ($expectedId !== null && $id !== $expectedId) {
                throw new InvalidArgumentException('El RPT filtrado contiene otro identificador de sesión.');
            }
            if (strlen($id) > 190 || strlen($line) > 1024 * 1024) {
                ++$skipped;
                if ($kind === 'GLOBAL') { ++$globalSeen; ++$globalRejected; }
                continue;
            }
            if (! in_array($kind, self::KNOWN_KINDS, true)) {
                // The original private RPT archive retains the complete telemetry.
                // Do not publish unknown lines in a tactical or GLOBAL replay.
                $key = isset($unknownKinds[$kind]) || count($unknownKinds) < 64 ? $kind : 'OTHER';
                $unknownKinds[$key] = ($unknownKinds[$key] ?? 0) + 1;
                continue;
            }
            if ($kind === 'GLOBAL') { ++$globalSeen; }
            if (! isset($sessions[$id])) {
                if (count($sessions) >= 64) {
                    throw new InvalidArgumentException('Demasiadas sesiones en un RPT.');
                }
                $sessions[$id] = [
                    'id' => $id, 'title' => mb_substr($missionName ?: ($missionFile ?: $fallback), 0, 255),
                    'world_id' => null, 'world_size_m' => null, 'started_at' => self::startedAt($id),
                    'duration_seconds' => 0.0, 'closed' => false, 'player_samples' => 0, 'content' => '',
                    'launch_id' => null, 'launch_invalid' => false, 'start_seen' => false,
                    'buffer' => $spoolDirectory === null ? null : new OdinSessionBuffer($spoolDirectory),
                ];
            }
            $s = &$sessions[$id];
            if ($kind === 'START') {
                $launch = null;
                if (preg_match('/(?:^|\s)launch_id=([^\s]+)$/D', $payload, $tag)
                    && preg_match('/\A[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/iD', $tag[1])
                    && strtolower($tag[1]) !== '00000000-0000-0000-0000-000000000000') {
                    $launch = strtolower($tag[1]);
                }
                if (substr_count($payload, 'launch_id=') > ($launch === null ? 0 : 1)
                    || ($s['start_seen'] && $s['launch_id'] !== $launch)) { $s['launch_invalid'] = true; }
                $s['launch_id'] = $launch;
                $s['start_seen'] = true;
                $s['title'] = mb_substr($missionName ?: ($missionFile ?: $s['title']), 0, 255);
                if (preg_match('/^([\w-]+)(?:\s|$)/', $payload, $world)) {
                    $s['world_id'] = substr($world[1], 0, 190);
                }
                if (preg_match('/\bsize=(\d+)(?:\.\d+)?\b/', $payload, $size) && (float) $size[1] > 0 && (float) $size[1] <= 10000000) {
                    $s['world_size_m'] = (int) $size[1];
                }
            } elseif ($kind === 'END') {
                $stamp = strtok($payload, " \t");
                if (! is_numeric($stamp) || ! self::validTime((float) $stamp)) {
                    ++$skipped;
                    unset($s);
                    continue;
                }
                $s['closed'] = true;
                $s['duration_seconds'] = max($s['duration_seconds'], (float) $stamp);
            } else {
                try {
                    $offset = 0;
                    $data = self::value($payload, $offset);
                    if (trim(substr($payload, $offset)) !== '' || ! is_array($data)
                        || ! self::validTime($data[0] ?? null)
                        || ($kind === 'GLOBAL' ? ! self::validGlobalSample($data) : ! self::number($data[1] ?? null))) {
                        throw new InvalidArgumentException('Muestra inválida');
                    }
                    if ($kind === 'PLAYER') {
                        if (! is_string($data[2] ?? null) || ! is_string($data[3] ?? null)
                            || ! self::vector($data[4] ?? null) || ! self::vector($data[5] ?? null)
                            || ! is_array($data[6] ?? null)) {
                            throw new InvalidArgumentException('PLAYER inválido');
                        }
                        ++$s['player_samples'];
                    }
                    $s['duration_seconds'] = max($s['duration_seconds'], (float) $data[0]);
                } catch (InvalidArgumentException) {
                    ++$skipped;
                    if ($kind === 'GLOBAL') { ++$globalRejected; }
                    unset($s);
                    continue;
                }
            }
            if ($kind === 'GLOBAL') { ++$globalAccepted; }
            // Canonical wrapper strips all unrelated RPT material (including paths/IPs).
            $canonical = '"ODIN '.$kind.' '.$id.' '.str_replace('"', '""', $payload)."\"\n";
            if ($s['buffer'] !== null) { $s['buffer']->append($canonical); }
            else { $s['content'] .= $canonical; }
            unset($s);
        }
        $valid = array_values(array_filter($sessions, fn ($s) => $s['player_samples'] > 0));
        foreach ($valid as &$session) {
            if ($spoolDirectory === null) { unset($session['buffer']); }
            else { $session['buffer']->finish(); unset($session['content']); }
        }
        unset($session);
        return [
            'sessions' => $valid,
            'skipped' => $skipped,
            'global_seen' => $globalSeen,
            'global_accepted' => $globalAccepted,
            'global_rejected' => $globalRejected,
            'unknown_kinds' => $unknownKinds,
        ];
    }

    public static function startedAt(string $id): ?string
    {
        $parts = explode('-', $id);
        if (count($parts) < 6) { return null; }
        [$y, $m, $d, $h, $i, $s] = array_map('intval', array_slice($parts, 0, 6));
        if ($y < 1970 || $y > 2100 || ! checkdate($m, $d, $y) || $h > 23 || $i > 59 || $s > 59) { return null; }
        return (new DateTimeImmutable(sprintf('%04d-%02d-%02d %02d:%02d:%02d', $y, $m, $d, $h, $i, $s), new DateTimeZone('UTC')))->format('Y-m-d H:i:s');
    }

    /** Both the newer batched format and the flat per-entity format seen in live ODIN RPTs. */
    private static function validGlobalSample(array $data): bool
    {
        if (is_array($data[1] ?? null)) { return true; }
        // [time, id, class, kind, position, heading, velocity, alive, faction, type, label, sideCode]
        return count($data) === 12
            && is_string($data[1]) && $data[1] !== ''
            && is_string($data[2])
            && is_string($data[3]) && in_array($data[3], ['ai', 'vehicle', 'emptyVehicle', 'aircraft', 'ship', 'static', 'mine', 'removed'], true)
            && self::vector($data[4])
            && self::number($data[5]) && self::vector($data[6])
            && is_bool($data[7])
            && is_string($data[8]) && is_string($data[9]) && is_string($data[10])
            && self::number($data[11]);
    }

    private static function number(mixed $v): bool
    {
        return (is_int($v) || is_float($v)) && is_finite((float) $v);
    }

    private static function validTime(mixed $v): bool
    {
        return self::number($v) && $v >= 0 && $v <= 31536000;
    }

    private static function vector(mixed $v): bool
    {
        return is_array($v) && count($v) >= 2 && count(array_filter($v, self::number(...))) === count($v);
    }

    /** SQF arrays are not JSON: quoted strings use doubled quotes. Never evaluate them. */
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

    public static function extends(string $previous, string $next): bool
    {
        return strlen($next) > strlen($previous) && str_starts_with($next, $previous);
    }
}
