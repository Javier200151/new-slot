<?php

namespace App\Services\Odin;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;

final class OdinPublicationService
{
    public function approve(object $row, string $file, string $title, int $userId): string
    {
        if (! is_file($file) || filesize($file) > (int) config('odin.max_rpt_kib', 65536) * 1024) {
            throw new InvalidArgumentException('La copia revisada supera el límite o no existe.');
        }
        $max = min(OdinRptParser::MAX_BYTES, (int) config('odin.max_expanded_rpt_kib', 131072) * 1024);
        OdinRptFile::uploadHash($file, $max);
        $stream = OdinRptFile::open($file);
        if (! is_resource($stream)) { throw new InvalidArgumentException('No se pudo abrir la copia revisada.'); }
        try { $result = (new OdinRptParser)->parseStream($stream, $title, $row->odin_session_id, $max); }
        finally { fclose($stream); }
        if (count($result['sessions']) !== 1 || $result['skipped'] !== 0 || $result['sessions'][0]['id'] !== $row->odin_session_id) {
            throw new InvalidArgumentException('La copia debe contener una única sesión revisada y válida.');
        }
        $session = $result['sessions'][0];
        $id = (string) Str::uuid();
        $disk = Storage::disk('odin');
        $path = 'publications/'.$id.'.rpt';
        if (! $disk->put($path, $session['content'])) { throw new \RuntimeException('No se pudo guardar la publicación.'); }
        try {
            DB::table('odin_publications')->insert([
                'id' => $id, 'recording_id' => $row->id, 'revision_id' => $row->revision_id,
                'approved_by' => $userId, 'title' => $title,
                'sha256' => hash('sha256', $session['content']), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $error) { $disk->delete($path); throw $error; }
        return $id;
    }
}
