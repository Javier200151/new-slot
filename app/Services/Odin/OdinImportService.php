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
            $import = DB::table('odin_imports')->where('id', $id)->first();
            $path = 'imports/'.$id.'.rpt';
            $stream = OdinRptFile::open($disk->path($path));
            if (! is_resource($stream)) { throw new RuntimeException('No se pudo abrir el RPT.'); }
            try {
                $result = $parser->parseStream($stream, $import->mission_name ?? 'Evento ODIN',
                    $import->expected_session_id ?? null,
                    min(OdinRptParser::MAX_BYTES, (int) config('odin.max_expanded_rpt_kib', 131072) * 1024));
            } finally { fclose($stream); }
            if (! $result['sessions']) { throw new \InvalidArgumentException('El RPT no contiene muestras PLAYER válidas.'); }
            $messages = ['recordings' => [], 'warnings' => []];
            if ($result['skipped']) { $messages['warnings'][] = $result['skipped'].' registros inválidos omitidos.'; }
            foreach ($result['sessions'] as $s) {
                DB::transaction(function () use ($import, $s, $disk, &$messages): void {
                    $now = now();
                    $recordId = (string) Str::uuid();
                    DB::table('odin_recordings')->insertOrIgnore([
                        'id' => $recordId, 'server_id' => $import->server_id, 'odin_session_id' => $s['id'],
                        'operation_id' => $import->operation_id, 'uploaded_by' => $import->uploaded_by,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                    $r = DB::table('odin_recordings')->where('server_id', $import->server_id)
                        ->where('odin_session_id', $s['id'])->lockForUpdate()->first();
                    if ((string) $r->operation_id !== (string) $import->operation_id
                        && ! (($import->source_profile ?? null) !== null && $import->operation_id === null)) {
                        $messages['warnings'][] = 'Sesión existente asociada a otro evento; requiere revisión.';
                        return;
                    }
                    $messages['recordings'][] = $r->id;
                    $hash = hash('sha256', $s['content']);
                    if (DB::table('odin_revisions')->where('recording_id', $r->id)->where('sha256', $hash)->exists()) { return; }
                    $current = $r->current_revision_id ? DB::table('odin_revisions')->where('id', $r->current_revision_id)->first() : null;
                    $status = 'ready';
                    if ($current) {
                        $old = $disk->get(OdinCatalog::revisionPath($current->id));
                        if (is_string($old) && str_starts_with($old, $s['content'])) { return; }
                        if (! is_string($old) || ! OdinRptParser::extends($old, $s['content'])
                            || $s['player_samples'] < $current->player_samples
                            || $s['duration_seconds'] < (float) $current->duration_seconds
                            || ($current->closed && ! $s['closed'])) {
                            $status = 'review';
                            $messages['warnings'][] = 'Versión divergente o sin nuevas muestras; requiere revisión.';
                        }
                    }
                    $revision = (string) Str::uuid();
                    if (! $disk->put(OdinCatalog::revisionPath($revision), $s['content'])) {
                        throw new RuntimeException('No se pudo guardar la revisión');
                    }
                    DB::table('odin_revisions')->insert([
                        'id' => $revision, 'recording_id' => $r->id, 'import_id' => $import->id, 'sha256' => $hash,
                        'title' => $s['title'], 'world_id' => $s['world_id'], 'world_size_m' => $s['world_size_m'],
                        'started_at' => $s['started_at'], 'duration_seconds' => $s['duration_seconds'],
                        'closed' => $s['closed'], 'player_samples' => $s['player_samples'], 'status' => $status,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                    if ($status === 'ready') {
                        DB::table('odin_recordings')->where('id', $r->id)->update(['current_revision_id' => $revision, 'updated_at' => $now]);
                    }
                }, 3);
            }
            DB::table('odin_imports')->where('id', $id)->update(['status' => 'lista', 'messages' => json_encode($messages, JSON_THROW_ON_ERROR), 'updated_at' => now()]);
        } catch (\Throwable $e) {
            $invalid = $e instanceof \InvalidArgumentException;
            DB::table('odin_imports')->where('id', $id)->update([
                'status' => $invalid ? 'error' : 'pendiente', 'messages' => json_encode(['recordings' => [], 'warnings' => [
                    $e instanceof \InvalidArgumentException ? $e->getMessage() : 'No se pudo procesar el RPT.',
                ]], JSON_THROW_ON_ERROR), 'updated_at' => now(),
            ]);
            if (! $invalid) { throw $e; }
        }
    }
}
