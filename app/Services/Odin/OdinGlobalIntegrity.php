<?php

namespace App\Services\Odin;

use App\Jobs\ProcessOdinImport;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Compares the ORIGINAL private RPT with the currently published canonical revision.
 * Automatic recovery is restricted to verified GLOBAL-only enrichments; never blindly
 * rerun a completed import or release GLOBAL through the public viewer.
 */
final class OdinGlobalIntegrity
{
    public function run(int $limit = 3): array
    {
        $out = ['checked' => 0, 'healthy' => 0, 'queued' => 0, 'requires_attention' => 0, 'errors' => 0];
        if (!config('odin.enabled') || !Schema::hasTable('odin_global_checks')) return $out;
        $parserSha = hash_file('sha256', app_path('Services/Odin/OdinRptParser.php'));
        $lock = Cache::lock('odin:global-integrity-scan', 600);
        if (!$lock->get()) return $out;
        try {
            // Recent authenticated collector imports only. Manual and historical tactical
            // recordings stay valid; a source with no GLOBAL cannot be repaired locally.
            $rows = DB::table('odin_imports as i')
                ->join('odin_recordings as r', function ($j): void {
                    $j->on('r.server_id', '=', 'i.server_id')
                      ->on('r.odin_session_id', '=', 'i.expected_session_id');
                })
                ->join('odin_revisions as v', 'v.id', '=', 'r.current_revision_id')
                ->whereColumn('v.import_id', 'i.id')
                ->leftJoin('odin_global_checks as c', 'c.import_id', '=', 'i.id')
                ->whereNotNull('i.source_profile')->where('i.status', 'lista')
                ->where('i.created_at', '>=', now()->subDays(30))
                ->where('v.status', 'ready')
                ->where(function ($q) use ($parserSha): void {
                    $q->whereNull('c.checked_at')
                        ->orWhereColumn('c.revision_id', '!=', 'v.id')
                        ->orWhere('c.parser_sha', '!=', $parserSha)
                        ->orWhere(function ($sub): void {
                            $sub->where('c.status', 'reintento_encolado')
                                ->where('c.checked_at', '<', now()->subMinutes(15));
                        })
                        ->orWhere('c.checked_at', '<', now()->subDay());
                })
                ->orderByDesc('i.created_at')->limit(100)
                ->select('i.id as import_id', 'i.server_id', 'i.expected_session_id',
                    'i.sha256 as source_sha', 'i.operation_id as import_operation_id',
                    'i.source_profile', 'i.status as import_status', 'r.id as recording_id',
                    'r.launch_id', 'r.operation_id', 'r.current_revision_id',
                    'v.sha256 as revision_sha', 'v.player_samples', 'v.duration_seconds', 'v.closed')
                ->get();
            foreach ($rows as $row) {
                if ($out['checked'] >= max(1, min(10, $limit))) break;
                ++$out['checked'];
                try {
                    $status = $this->check($row);
                    if ($status === 'correcto') ++$out['healthy'];
                    elseif ($status === 'reintento_encolado') ++$out['queued'];
                    else ++$out['requires_attention'];
                } catch (Throwable $e) {
                    report($e);
                    $this->save($row, 'error_comprobacion', null, null, mb_substr($e->getMessage(), 0, 255));
                    ++$out['errors'];
                }
            }
            // Failed imports rejected by an earlier parser may have NO revision yet.
            // Retry only after the current parser validates every GLOBAL record.
            $failed = DB::table('odin_imports as i')
                ->leftJoin('odin_global_checks as c', 'c.import_id', '=', 'i.id')
                ->where('i.status', 'error')->whereNotNull('i.source_profile')
                ->whereNotNull('i.expected_session_id')
                ->where('i.messages', 'like', '%ODIN GLOBAL%')
                ->where('i.created_at', '>=', now()->subDays(30))
                ->where(function ($q) use ($parserSha): void {
                    $q->whereNull('c.checked_at')
                        ->orWhere('c.parser_sha', '!=', $parserSha)
                        ->orWhere('c.checked_at', '<', now()->subDay());
                })->orderByDesc('i.created_at')->limit(20)
                ->select('i.id as import_id', 'i.server_id', 'i.expected_session_id',
                    'i.sha256 as source_sha', 'i.operation_id as import_operation_id',
                    'i.source_profile', 'i.status as import_status')
                ->get();
            foreach ($failed as $row) {
                if ($out['checked'] >= max(1, min(10, $limit))) break;
                ++$out['checked'];
                $row->recording_id = null;
                $row->current_revision_id = null;
                try {
                    $status = $this->checkFailed($row);
                    if ($status === 'reintento_encolado') ++$out['queued'];
                    else ++$out['requires_attention'];
                } catch (Throwable $e) {
                    report($e);
                    $this->save($row, 'error_comprobacion', null, null, mb_substr($e->getMessage(), 0, 255));
                    ++$out['errors'];
                }
            }
        } finally { $lock->release(); }
        return $out;
    }

    private function check(object $row): string
    {
        $disk = Storage::disk('odin');
        $source = $disk->path('imports/'.$row->import_id.'.rpt');
        $revision = $disk->path(OdinCatalog::revisionPath($row->current_revision_id));
        if (!is_file($source) || is_link($source) || !is_file($revision) || is_link($revision)) {
            return $this->save($row, 'archivo_no_disponible', null, null, 'Original o revisión fuera de caché local.');
        }
        $sid = (string)$row->expected_session_id;
        $sourceFingerprint = self::fingerprint($source, $sid);
        $publishedFingerprint = self::fingerprint($revision, $sid);
        $sourceCount = $sourceFingerprint['count'];
        $publishedCount = $publishedFingerprint['count'];
        if ($sourceCount === 0) {
            return $this->save($row, 'sin_global_origen', 0, $publishedCount,
                'El original importado no contiene GLOBAL. Necesita nueva copia del recolector.');
        }
        if ($sourceCount === $publishedCount && hash_equals($sourceFingerprint['sha256'], $publishedFingerprint['sha256'])) {
            return $this->save($row, 'correcto', $sourceCount, $publishedCount);
        }
        if ($publishedCount >= $sourceCount) {
            return $this->save($row, 'revision_divergente', $sourceCount, $publishedCount);
        }
        $old = DB::table('odin_global_checks')->where('import_id', $row->import_id)->first();
        if ((int)($old->attempts ?? 0) >= 3) {
            return $this->save($row, 'requiere_revision', $sourceCount, $publishedCount,
                'Límite de tres reintentos alcanzado.');
        }
        $max = min(OdinRptParser::MAX_BYTES, (int)config('odin.max_expanded_rpt_kib', 131072) * 1024);
        if (!hash_equals((string)$row->source_sha, OdinRptFile::uploadHash($source, $max))
            || !hash_equals((string)$row->revision_sha, OdinRptFile::uploadHash($revision, $max))) {
            return $this->save($row, 'integridad_incorrecta', $sourceCount, $publishedCount);
        }
        $import = DB::table('odin_imports')->where('id', $row->import_id)->first();
        $stream = OdinRptFile::open($source);
        if (!is_resource($stream)) {
            return $this->save($row, 'archivo_no_disponible', $sourceCount, $publishedCount);
        }
        try {
            $parsed = (new OdinRptParser())->parseStream($stream, $import->mission_name ?? 'ODIN',
                $sid, $max, $disk->path('work'));
        } finally { fclose($stream); }
        $session = $parsed['sessions'][0] ?? null;
        if (count($parsed['sessions']) !== 1 || !$session
            || ($parsed['global_seen'] ?? -1) !== $sourceCount
            || ($parsed['global_accepted'] ?? -1) !== $sourceCount
            || ($parsed['global_rejected'] ?? -1) !== 0
            || ($parsed['skipped'] ?? -1) !== 0
            || !$session['closed'] || !empty($session['launch_invalid'])
            || $session['id'] !== $sid
            || $session['player_samples'] < $row->player_samples
            || $session['duration_seconds'] < (float)$row->duration_seconds
            || !$session['buffer']->isGlobalOnlyEnrichment($revision)) {
            return $this->save($row, 'requiere_revision', $sourceCount, $publishedCount,
                'El contenido no es un enriquecimiento GLOBAL íntegro y compatible.');
        }
        $launch = (new OdinLaunchPolicy())->importLaunch($import, $session);
        if (!$launch || $session['launch_id'] !== $launch->id
            || ($row->launch_id !== null && $row->launch_id !== $launch->id)
            || ($row->operation_id !== null && (string)$row->operation_id !== (string)$launch->operation_id)) {
            return $this->save($row, 'requiere_revision', $sourceCount, $publishedCount,
                'La procedencia del lanzamiento no permite el reprocesado automático.');
        }
        if (OdinArchive::enabled() && !OdinArchive::room($max)) {
            return $this->save($row, 'espacio_insuficiente', $sourceCount, $publishedCount);
        }
        // Reserve only this completed import under DB locks, protecting against
        // simultaneous admin operations and a changed current revision.
        $reserved = DB::transaction(function () use ($row, $sourceCount, $publishedCount): bool {
            $imp = DB::table('odin_imports')->where('id', $row->import_id)->lockForUpdate()->first();
            $recording = DB::table('odin_recordings')->where('id', $row->recording_id)->lockForUpdate()->first();
            $rev = DB::table('odin_revisions')->where('id', $row->current_revision_id)->lockForUpdate()->first();
            if (!$imp || $imp->status !== 'lista' || $imp->sha256 !== $row->source_sha
                || $imp->expected_session_id !== $row->expected_session_id
                || !$recording || $recording->current_revision_id !== $row->current_revision_id
                || !$rev || $rev->status !== 'ready' || $rev->sha256 !== $row->revision_sha) return false;
            $check = DB::table('odin_global_checks')->where('import_id', $row->import_id)->lockForUpdate()->first();
            if ((int)($check->attempts ?? 0) >= 3) return false;
            DB::table('odin_imports')->where('id', $row->import_id)->where('status', 'lista')
                ->update(['status' => 'pendiente', 'updated_at' => now()]);
            $this->save($row, 'reintento_encolado', $sourceCount, $publishedCount, null, (int)($check->attempts ?? 0) + 1);
            return true;
        }, 3);
        if (!$reserved) return $this->save($row, 'estado_modificado', $sourceCount, $publishedCount);
        // No re-upload, no new recording UUID. Worker uses the current parser and
        // ImportService, which retain previous published revisions.
        try {
            ProcessOdinImport::dispatch($row->import_id);
        } catch (Throwable $e) {
            // A queue outage must not strand the import as 'pendiente' forever.
            DB::table('odin_imports')->where('id', $row->import_id)
                ->where('status', 'pendiente')->update(['status' => 'lista', 'updated_at' => now()]);
            throw $e;
        }
        return 'reintento_encolado';
    }

    /** Retry previously rejected GLOBAL imports only after complete revalidation. */
    private function checkFailed(object $row): string
    {
        $disk = Storage::disk('odin');
        $source = $disk->path('imports/'.$row->import_id.'.rpt');
        if (!is_file($source) || is_link($source)) {
            return $this->save($row, 'archivo_no_disponible', null, null);
        }
        $old = DB::table('odin_global_checks')->where('import_id', $row->import_id)->first();
        if ((int)($old->attempts ?? 0) >= 3) {
            return $this->save($row, 'requiere_revision', null, null, 'Límite de reintentos alcanzado.');
        }
        $max = min(OdinRptParser::MAX_BYTES, (int)config('odin.max_expanded_rpt_kib', 131072) * 1024);
        if (!hash_equals((string)$row->source_sha, OdinRptFile::uploadHash($source, $max))) {
            return $this->save($row, 'integridad_incorrecta', null, null);
        }
        $sourceCount = self::countGlobal($source, $row->expected_session_id);
        if ($sourceCount === 0) {
            return $this->save($row, 'sin_global_origen', 0, null);
        }
        $import = DB::table('odin_imports')->where('id', $row->import_id)->first();
        $stream = OdinRptFile::open($source);
        if (!is_resource($stream)) return $this->save($row, 'archivo_no_disponible', $sourceCount, null);
        try {
            $parsed = (new OdinRptParser())->parseStream($stream, $import->mission_name ?? 'ODIN',
                $row->expected_session_id, $max, $disk->path('work'));
        } finally { fclose($stream); }
        $session = $parsed['sessions'][0] ?? null;
        if (count($parsed['sessions']) !== 1 || !$session
            || ($parsed['global_seen'] ?? -1) !== $sourceCount
            || ($parsed['global_accepted'] ?? -1) !== $sourceCount
            || ($parsed['global_rejected'] ?? -1) !== 0
            || ($parsed['skipped'] ?? -1) !== 0
            || !$session['closed'] || !empty($session['launch_invalid'])) {
            return $this->save($row, 'requiere_revision', $sourceCount, null,
                'El parser actual todavía no acepta íntegramente GLOBAL.');
        }
        $launch = (new OdinLaunchPolicy())->importLaunch($import, $session);
        if (!$launch || $session['launch_id'] !== $launch->id) {
            return $this->save($row, 'requiere_revision', $sourceCount, null,
                'El lanzamiento no permite el reintento automático.');
        }
        $record = DB::table('odin_recordings')->where('server_id', $import->server_id)
            ->where('odin_session_id', $row->expected_session_id)->first();
        if ($record && ($record->server_id !== $import->server_id
            || ($record->launch_id !== null && $record->launch_id !== $launch->id)
            || ($record->operation_id !== null && (string)$record->operation_id !== (string)$launch->operation_id))) {
            return $this->save($row, 'requiere_revision', $sourceCount, null, 'Grabación existente asociada a otro lanzamiento.');
        }
        if ($record && $record->current_revision_id) {
            $rev = DB::table('odin_revisions')->where('id', $record->current_revision_id)->first();
            $oldPath = $rev ? $disk->path(OdinCatalog::revisionPath($rev->id)) : '';
            if (!$rev || $rev->status !== 'ready' || !is_file($oldPath)
                || !hash_equals((string)$rev->sha256, OdinRptFile::uploadHash($oldPath, $max))
                || !$session['buffer']->isGlobalOnlyEnrichment($oldPath)
                || $session['player_samples'] < $rev->player_samples
                || $session['duration_seconds'] < (float)$rev->duration_seconds) {
                return $this->save($row, 'requiere_revision', $sourceCount, null,
                    'Revisión existente divergente.');
            }
            $row->recording_id = $record->id;
            $row->current_revision_id = $record->current_revision_id;
        }
        if (OdinArchive::enabled() && !OdinArchive::room($max)) {
            return $this->save($row, 'espacio_insuficiente', $sourceCount, null);
        }
        $reserved = DB::table('odin_imports')->where('id', $row->import_id)
            ->where('status', 'error')->where('sha256', $row->source_sha)
            ->where('messages', 'like', '%ODIN GLOBAL%')
            ->update(['status' => 'pendiente', 'updated_at' => now()]);
        if (!$reserved) return $this->save($row, 'estado_modificado', $sourceCount, null);
        $this->save($row, 'reintento_encolado', $sourceCount, null, null, (int)($old->attempts ?? 0) + 1);
        try {
            ProcessOdinImport::dispatch($row->import_id);
        } catch (Throwable $e) {
            DB::table('odin_imports')->where('id', $row->import_id)
                ->where('status', 'pendiente')->update(['status' => 'error', 'updated_at' => now()]);
            throw $e;
        }
        return 'reintento_encolado';
    }

    /** Count AND compare the actual ordered GLOBAL records, not just totals. */
    public static function fingerprint(string $path, string $sessionId): array
    {
        $stream = OdinRptFile::open($path);
        if (!is_resource($stream)) throw new \RuntimeException('Archivo ODIN ilegible.');
        $count = 0;
        $hash = hash_init('sha256');
        try {
            while (($raw = fgets($stream, 1024 * 1024 + 2)) !== false) {
                $line = rtrim($raw, "\r\n");
                // The original may contain unwrapped ODIN lines; canonical revisions
                // always quote payloads and double embedded quotes.
                if (preg_match('/"(ODIN GLOBAL '.preg_quote($sessionId, '/').' .*)"\s*$/D', $line, $wrapped)) {
                    $message = str_replace('""', '"', $wrapped[1]);
                } else {
                    $message = $line;
                }
                if (!preg_match('/\bODIN GLOBAL '.preg_quote($sessionId, '/').' (.*)$/D', $message, $match)) continue;
                $canonical = '"ODIN GLOBAL '.$sessionId.' '.str_replace('"', '""', $match[1])."\"\n";
                ++$count;
                hash_update($hash, $canonical);
            }
        } finally { fclose($stream); }
        return ['count' => $count, 'sha256' => hash_final($hash)];
    }

    public static function countGlobal(string $path, string $sessionId): int
    {
        return self::fingerprint($path, $sessionId)['count'];
    }

    private function save(object $row, string $status, ?int $source, ?int $published, ?string $detail = null, ?int $attempts = null): string
    {
        $old = DB::table('odin_global_checks')->where('import_id', $row->import_id)->first();
        DB::table('odin_global_checks')->updateOrInsert(['import_id' => $row->import_id], [
            'recording_id' => $row->recording_id, 'revision_id' => $row->current_revision_id,
            'status' => $status, 'parser_sha' => hash_file('sha256', app_path('Services/Odin/OdinRptParser.php')), 'source_global' => $source, 'published_global' => $published,
            'attempts' => $attempts ?? (int)($old->attempts ?? 0), 'detail' => $detail,
            'checked_at' => now(), 'created_at' => $old->created_at ?? now(), 'updated_at' => now(),
        ]);
        return $status;
    }
}
