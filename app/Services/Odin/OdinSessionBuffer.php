<?php
namespace App\Services\Odin;

use RuntimeException;

/** A bounded-memory canonical replay spool, on the private ODIN disk, not PHP RAM. */
final class OdinSessionBuffer
{
    private string $path;
    private $writer = null;
    private $hash;
    private ?string $digest = null;
    public int $bytes = 0;

    public function __construct(string $directory)
    {
        if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) { throw new RuntimeException('No se pudo crear el directorio temporal ODIN.'); }
        $path = tempnam($directory, 'replay-');
        if ($path === false || realpath(dirname($path)) !== realpath($directory)) { if ($path) @unlink($path); throw new RuntimeException('No se pudo crear el temporal ODIN.'); }
        $this->path = $path;
        $this->writer = gzopen($path, 'wb6');
        if (!$this->writer) { throw new RuntimeException('No se pudo abrir el temporal ODIN.'); }
        $this->hash = hash_init('sha256');
    }
    public function append(string $line): void
    {
        if (!is_resource($this->writer) || gzwrite($this->writer, $line) !== strlen($line)) { throw new RuntimeException('Escritura incompleta ODIN.'); }
        hash_update($this->hash, $line);
        $this->bytes += strlen($line);
    }
    public function finish(): string
    {
        if ($this->digest === null) {
            if (!gzclose($this->writer)) { throw new RuntimeException('No se pudo finalizar el temporal ODIN.'); }
            $this->writer = null;
            $this->digest = hash_final($this->hash);
        }
        return $this->digest;
    }
    public function path(): string { $this->finish(); return $this->path; }
    /** Compare canonical bytes, including legacy uncompressed revisions. -1 = new prefix, 1 = old prefix, 0 = identical, null = divergent. */
    public function compare(string $old): ?int
    {
        $a = OdinRptFile::open($old); $b = OdinRptFile::open($this->path());
        try {
            if (!is_resource($a) || !is_resource($b)) { return null; }
            while (true) {
                $left = self::block($a); $right = self::block($b);
                $n = min(strlen($left), strlen($right));
                if (substr($left, 0, $n) !== substr($right, 0, $n)) { return null; }
                if (strlen($left) !== strlen($right)) { return strlen($left) > strlen($right) ? -1 : 1; }
                if ($left === '') { return 0; }
            }
        } finally { if (is_resource($a)) fclose($a); if (is_resource($b)) fclose($b); }
    }
    /**
     * Safe recovery of missing GLOBAL telemetry in a closed canonical replay.
     * Existing samples (including START/END, positions, medical and contacts) must
     * remain byte-for-byte identical, in order. Only additional GLOBAL lines pass.
     * Both streams are read incrementally to avoid loading a whole recording in RAM.
     */
    public function isGlobalOnlyEnrichment(string $old): bool
    {
        $previous = OdinRptFile::open($old);
        $updated = OdinRptFile::open($this->path());
        if (! is_resource($previous) || ! is_resource($updated)) {
            if (is_resource($previous)) { fclose($previous); }
            if (is_resource($updated)) { fclose($updated); }
            return false;
        }
        $added = 0;
        try {
            while (($line = fgets($updated, 1048578)) !== false) {
                if (! str_ends_with($line, "\n")) { return false; }
                if (str_starts_with($line, '"ODIN GLOBAL ')) {
                    ++$added;
                    continue;
                }
                $prior = fgets($previous, 1048578);
                if ($prior === false || $prior !== $line
                    || str_starts_with($prior, '"ODIN GLOBAL ')) { return false; }
            }
            return $added > 0 && fgets($previous, 1048578) === false && feof($previous);
        } finally {
            fclose($previous);
            fclose($updated);
        }
    }

    private static function block($s): string
    {
        $out = '';
        while (strlen($out) < 65536 && !feof($s)) {
            $part = fread($s, 65536 - strlen($out));
            if ($part === false || ($part === '' && !feof($s))) { throw new RuntimeException('Lectura incompleta ODIN.'); }
            $out .= $part;
        }
        return $out;
    }
    public function __destruct()
    {
        if (is_resource($this->writer)) { gzclose($this->writer); }
        if (isset($this->path)) { @unlink($this->path); }
    }
}
