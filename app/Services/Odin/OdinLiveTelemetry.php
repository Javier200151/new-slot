<?php

namespace App\Services\Odin;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/** Read bounded RPT tails; never interpret arbitrary RPT text as a command. */
final class OdinLiveTelemetry
{
    /** Only the primary dedicated RPT from this process, never an HC or an older mission. */
    public static function selectRpt(array $catalog, DateTimeInterface $started, string $sourceName = 'server'): ?array
    {
        if (preg_match('/\Ahc(?:[0-9]+|[-_]|\z)/i', $sourceName)) { return null; }
        $files = [];
        $canonical = static fn (string $source): string => in_array(strtolower($source), ['server', 'servidor'], true) ? 'servidor' : strtolower($source);
        $add = static function ($row, $source) use (&$files, $started, $sourceName, $canonical): void {
            if (!is_array($row) || !is_string($source) ||  $canonical($source) !== $canonical($sourceName)
                || !preg_match('/\A[A-Za-z0-9_-]{1,64}\z/D', $source)) { return; }
            $name = $row['nombre'] ?? $row['archivo'] ?? $row['name'] ?? null;
            if (!is_string($name) || !preg_match('/\Aarma3server(?:_x64)?_(\d{4}-\d{2}-\d{2}_\d{2}-\d{2}-\d{2})\.rpt\z/iD', $name, $m)) { return; }
            $fileStarted = DateTimeImmutable::createFromFormat('!Y-m-d_H-i-s', $m[1], new DateTimeZone('Europe/Madrid'));
            if (!$fileStarted || $fileStarted->format('Y-m-d_H-i-s') !== $m[1]
                || abs($fileStarted->getTimestamp() - $started->getTimestamp()) > 120) { return; }
            $key = $source.':'.$name;
            $modified = null;
            if (is_string($row['modificado'] ?? null)) {
                try { $modified = new DateTimeImmutable($row['modificado']); } catch (\Exception) { }
            }
            $candidate = ['source' => $source, 'name' => $name,
                'delta' => abs($fileStarted->getTimestamp() - $started->getTimestamp()),
                'latest' => $row['ultimo'] ?? null, 'modified' => $modified];
            // Flat catalog metadata takes precedence over nested names without metadata.
            if (!isset($files[$key]) || $candidate['latest'] !== null || $candidate['modified'] !== null) {
                $files[$key] = $candidate;
            }
        };
        foreach (($catalog['fuentes'] ?? $catalog['sources'] ?? []) as $group) {
            if (!is_array($group)) { continue; }
            $source = $group['id'] ?? $group['clave'] ?? $group['fuente'] ?? $group['codigo'] ?? null;
            foreach (($group['archivos'] ?? $group['logs'] ?? []) as $row) { $add($row, $source); }
        }
        foreach (($catalog['archivos'] ?? $catalog['logs'] ?? (array_is_list($catalog) ? $catalog : [])) as $row) {
            if (!is_array($row)) { continue; }
            $source = $row['fuente'] ?? $row['source'] ?? null;
            if (is_array($source)) { $source = $source['id'] ?? $source['clave'] ?? null; }
            $add($row, $source);
        }
        $files = array_values(array_filter($files, static fn (array $file): bool =>
            $file['modified'] === null || $file['modified']->getTimestamp() >= $started->getTimestamp()));
        if (!$files) { return null; }
        $latest = array_values(array_filter($files, static fn (array $file): bool => $file['latest'] === true));
        if (count($latest) > 1) { return null; }
        if (count($latest) === 1) {
            $candidate = $latest[0];
            // A latest flag alone is insufficient if a different file matches the process better.
            foreach ($files as $file) {
                if ($file !== $candidate && $file['delta'] <= $candidate['delta']) { return null; }
            }
            if ($candidate['modified'] === null) { return null; }
        } elseif (count($files) === 1 && $files[0]['latest'] !== false) {
            $candidate = $files[0];
        } else { return null; }
        return ['source' => $candidate['source'], 'name' => $candidate['name']];
    }

    /** Timestamp from START session UTC + elapsed seconds, not RPT file write time. */
    public static function sessionEpoch(string $session): ?float
    {
        if (!preg_match('/\A(\d{4})-(\d{1,2})-(\d{1,2})-(\d{1,2})-(\d{1,2})-(\d{1,2})-(\d{1,3})-\d{1,12}-\d{1,12}\z/D', $session, $m)) { return null; }
        [$y,$mo,$d,$h,$mi,$s,$ms] = array_map('intval', array_slice($m, 1));
        if ($y < 1970 || $y > 2100 || !checkdate($mo,$d,$y) || $h > 23 || $mi > 59 || $s > 59) { return null; }
        $utc = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', sprintf('%04d-%02d-%02d %02d:%02d:%02d',$y,$mo,$d,$h,$mi,$s), new DateTimeZone('UTC'));
        return $utc ? $utc->getTimestamp() + $ms / 1000 : null;
    }

    /** @return array{recent:bool,session:?string,launch_id:?string,start_seen:bool,age:?int} */
    public static function inspect(string $tail, DateTimeInterface $started, DateTimeInterface $now): array
    {
        $result = ['recent'=>false,'session'=>null,'launch_id'=>null,'start_seen'=>false,'age'=>null];
        if (strlen($tail) > 204800) { return $result; }
        $latest = null;
        $nowEpoch = (float) $now->format('U.u');
        $from = (float) $started->format('U.u') - 5;
        foreach (preg_split('/\r\n|\n|\r/', $tail) ?: [] as $line) {
            if (!preg_match('/\A\s*(?:\d{1,2}:\d{2}:\d{2}\s+)?"?ODIN (START|PLAYER|END) ([0-9-]{1,96})(?:\s|$)(.*)\z/D', $line, $m)) { continue; }
            $session = $m[2];
            $epoch = self::sessionEpoch($session);
            if ($epoch === null || $epoch < $from || $epoch > $nowEpoch + 5) { continue; }
            if ($m[1] === 'START') {
                $result = ['recent'=>false,'session'=>$session,'launch_id'=>null,'start_seen'=>true,'age'=>null];
                $latest = null;
                if (preg_match('/(?:^|\s)launch_id=([0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12})(?=\s|"|$)/iD', $m[3], $id)) { $result['launch_id'] = strtolower($id[1]); }
            } elseif ($m[1] === 'END') {
                $previousEpoch = $result['session'] ? self::sessionEpoch($result['session']) : null;
                if ($result['session'] === $session || $previousEpoch === null || $epoch > $previousEpoch) {
                    if ($result['session'] !== $session) { $result = ['recent'=>false,'session'=>$session,'launch_id'=>null,'start_seen'=>false,'age'=>null]; }
                    $result['recent'] = false; $result['age'] = null; $latest = null;
                    // Keep the session identity so a stray late PLAYER cannot revive a closed session.
                    $result['closed'] = true;
                }
            } elseif (preg_match('/\A\[([0-9]+(?:\.[0-9]+)?(?:[eE][+-]?[0-9]+)?),/', $m[3], $elapsed)
                && preg_match('/\]\s*"?\s*\z/D', $m[3])) {
                $seconds = (float) $elapsed[1];
                $sample = $epoch + $seconds;
                if (!is_finite($seconds) || $seconds > 86400 || $sample > $nowEpoch + 5 || $sample < $from) { continue; }
                if ($result['session'] !== $session) {
                    // A tail can start mid-session, but never let an older session displace the latest one.
                    $previousEpoch = $result['session'] ? self::sessionEpoch($result['session']) : null;
                    if ($previousEpoch !== null && $epoch <= $previousEpoch) { continue; }
                    $result = ['recent'=>false,'session'=>$session,'launch_id'=>null,'start_seen'=>false,'age'=>null];
                    $latest = null;
                }
                if ($result['closed'] ?? false) { continue; }
                $latest = max($latest ?? $sample, $sample);
            }
        }
        if ($latest !== null) {
            $result['age'] = (int) max(0, floor($nowEpoch - $latest));
            $result['recent'] = $result['age'] <= 90;
        }
        unset($result['closed']);
        return $result;
    }

    /** Never treat a checkbox, a START without samples, or an inaccessible log as verified recording. */
    public static function status(?array $telemetry, ?bool $expected, ?string $authorizedLaunch, ?int $players): string
    {
        if ($telemetry === null || $expected === null) { return 'unknown'; }
        if ($telemetry['recent']) {
            if (!$expected) { return 'unexpected'; }
            if ($authorizedLaunch === null || ($telemetry['start_seen'] && $telemetry['launch_id'] !== $authorizedLaunch)) { return 'unauthorized'; }
            return 'recording';
        }
        if (!$expected) { return 'disabled'; }
        if ($players === 0) { return 'waiting'; }
        return $players === null ? 'unknown' : 'missing';
    }
}
