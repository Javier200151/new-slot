<?php

namespace App\Services\Odin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

final class OdinImportService
{
    public function process(string $id, OdinRptParser $parser): void
    {
        $changed = DB::table('odin_imports')->where('id', $id)->where('status', 'pendiente')
            ->update(['status' => 'procesando', 'updated_at' => now()]);
        if (! $changed) { return; }
        $disk = Storage::disk('odin');
        try {
            if (OdinArchive::enabled() && !OdinArchive::room(min(OdinRptParser::MAX_BYTES,(int)config('odin.max_expanded_rpt_kib',131072)*1024))) { throw new RuntimeException('Espacio insuficiente para procesar ODIN.'); }
            $import = DB::table('odin_imports')->where('id', $id)->first();
            $path = 'imports/'.$id.'.rpt';
            $stream = OdinRptFile::open($disk->path($path));
            if (! is_resource($stream)) { throw new RuntimeException('No se pudo abrir el RPT.'); }
            try {
                $result = $parser->parseStream($stream, $import->mission_name ?? 'Evento ODIN',
                    $import->expected_session_id ?? null,
                    min(OdinRptParser::MAX_BYTES, (int) config('odin.max_expanded_rpt_kib', 131072) * 1024), $disk->path('work'));
            } finally { fclose($stream); }
            // Never report "lista" with GLOBAL silently missing from a revision.
            // Keep the original private RPT intact for a corrected parser/retry.
            if (($result['global_rejected'] ?? 0) > 0
                || ($result['global_seen'] ?? 0) !== ($result['global_accepted'] ?? 0)) {
                throw new \InvalidArgumentException('ODIN GLOBAL: '.($result['global_rejected'] ?? 0).
                    ' registros rechazados; RPT original conservado. Corregir el parser antes de reprocesar.');
            }
            if (! $result['sessions']) { throw new \InvalidArgumentException('El RPT no contiene muestras PLAYER válidas.'); }
            $messages = ['recordings' => [], 'warnings' => []];
            if ($result['skipped']) { $messages['warnings'][] = $result['skipped'].' registros inválidos omitidos.'; }
            if (! empty($result['unknown_kinds'])) {
                $parts = [];
                foreach ($result['unknown_kinds'] as $kind => $count) { $parts[] = $kind.'='.$count; }
                $messages['warnings'][] = 'Tipos ODIN no interpretados (conservados en el RPT original): '.implode(', ', $parts).'.';
            }
            // Validate every trusted session before publishing any revision.
            $launches = [];
            foreach ($result['sessions'] as $s) {
                $launches[$s['id']] = (new OdinLaunchPolicy)->importLaunch($import, $s);
            }
            foreach ($result['sessions'] as $s) {
                $launch = $launches[$s['id']];
                $operation = $launch ? $launch->operation_id : $import->operation_id;
                DB::transaction(function () use ($import, $s, $disk, &$messages, $launch, $operation): void {
                    $now = now();
                    $recordId = (string) Str::uuid();
                    DB::table('odin_recordings')->insertOrIgnore([
                        'id' => $recordId, 'server_id' => $import->server_id, 'odin_session_id' => $s['id'],
                        'operation_id' => $operation, 'uploaded_by' => $import->uploaded_by,
                        'created_at' => $now, 'updated_at' => $now,
                    ] + ($launch ? ['launch_id' => $launch->id] : []));
                    $r = DB::table('odin_recordings')->where('server_id', $import->server_id)
                        ->where('odin_session_id', $s['id'])->lockForUpdate()->first();
                    if ($launch && (($r->launch_id ?? null) !== null && $r->launch_id !== $launch->id
                        || ($r->operation_id !== null && (string) $r->operation_id !== (string) $operation))) {
                        $messages['warnings'][] = 'La sesión ya pertenece a otro lanzamiento u operativo; requiere revisión.';
                        return;
                    }
                    if (! $launch && (string) $r->operation_id !== (string) $operation
                        && ! (($import->source_profile ?? null) !== null && $operation === null)) {
                        $messages['warnings'][] = 'Sesión existente asociada a otro evento; requiere revisión.';
                        return;
                    }
                    $messages['recordings'][] = $r->id;
                    $hash = $s['buffer']->finish();
                    $same = DB::table('odin_revisions')->where('recording_id', $r->id)->where('sha256', $hash)->first();
                    if ($same) {
                        // Manual upload followed by an authenticated identical collector receipt.
                        if ($launch && $same->id === $r->current_revision_id && $same->status === 'ready') {
                            DB::table('odin_recordings')->where('id', $r->id)->update([
                                'launch_id' => $launch->id, 'operation_id' => $operation, 'updated_at' => $now,
                            ]);
                        }
                        return;
                    }
                    $current = $r->current_revision_id ? DB::table('odin_revisions')->where('id', $r->current_revision_id)->first() : null;
                    $status = 'ready';
                    if ($current) {
                        $old = $disk->path(OdinCatalog::revisionPath($current->id));
                        $relation = $s['buffer']->compare($old);
                        if ($relation === -1 || $relation === 0) { return; }
                        // Allow an authenticated collector to restore previously omitted GLOBAL
                        // samples when every existing canonical record remains byte-identical
                        // and in the original order. Any other difference stays in review.
                        $globalOnly = $launch !== null && $relation === null
                            && $s['buffer']->isGlobalOnlyEnrichment($old);
                        if (($relation !== 1 && ! $globalOnly)
                            || $s['player_samples'] < $current->player_samples
                            || $s['duration_seconds'] < (float) $current->duration_seconds
                            || ($current->closed && ! $s['closed'])) {
                            $status = 'review';
                            $messages['warnings'][] = 'Versión divergente o sin nuevas muestras; requiere revisión.';
                        }
                    }
                    $revision = (string) Str::uuid();
                    $data = fopen($s['buffer']->path(), 'rb');
                    try {
                        if (! $disk->put(OdinCatalog::revisionPath($revision), $data)) { throw new RuntimeException('No se pudo guardar la revisión'); }
                    } finally { fclose($data); }
                    DB::table('odin_revisions')->insert([
                        'id' => $revision, 'recording_id' => $r->id, 'import_id' => $import->id, 'sha256' => $hash,
                        'title' => $s['title'], 'world_id' => $s['world_id'], 'world_size_m' => $s['world_size_m'],
                        'started_at' => $s['started_at'], 'duration_seconds' => $s['duration_seconds'],
                        'closed' => $s['closed'], 'player_samples' => $s['player_samples'], 'status' => $status,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                    if ($status === 'ready') {
                        DB::table('odin_recordings')->where('id', $r->id)->update(['current_revision_id' => $revision, 'updated_at' => $now]
                            + ($launch ? ['launch_id' => $launch->id, 'operation_id' => $operation] : []));
                    }
                }, 3);
            }
            DB::table('odin_imports')->where('id', $id)->update(['status' => 'lista', 'messages' => json_encode($messages, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
            app(\App\Services\AuditLogger::class)->automaticReceipt('odin_import_processed', [
                'import_id' => $id, 'server_id' => $import->server_id, 'event_id' => $import->operation_id,
                'uploaded_by' => $import->uploaded_by, 'recording_ids' => $messages['recordings'],
                'warning_count' => count($messages['warnings']), 'result' => 'lista',
            ], 'odin-worker');
        } catch (\Throwable $e) {
            $invalid = $e instanceof \InvalidArgumentException;
            DB::table('odin_imports')->where('id', $id)->update([
                'status' => $invalid ? 'error' : 'pendiente', 'messages' => json_encode(['recordings' => [], 'warnings' => [
                    $e instanceof \InvalidArgumentException ? $e->getMessage() : 'No se pudo procesar el RPT.',
                ]], JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
            app(\App\Services\AuditLogger::class)->automaticReceipt('odin_import_processing_failed', [
                'import_id' => $id, 'result' => $invalid ? 'error' : 'reintento', 'exception_class' => $e::class,
            ], 'odin-worker');
            if (! $invalid) { throw $e; }
        }
    }
}
