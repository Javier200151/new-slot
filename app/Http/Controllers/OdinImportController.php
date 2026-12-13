<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessOdinImport;
use App\Models\Platform;
use App\Services\AuditLogger;
use App\Services\Odin\OdinCatalog;
use App\Services\Odin\OdinRptFile;
use App\Services\Odin\OdinRptParser;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class OdinImportController extends Controller
{
    public function store(Request $request)
    {
        $this->authorizeImport($request);
        $file = $this->checkUpload($request);
        $data = $request->validate([
            'rpt' => ['required', 'file', 'max:'.config('odin.max_rpt_kib', 65536)],
            'servidor_id' => ['required', 'string', 'max:64', Rule::in(array_unique([
                'operativos', 'academia', 'academia_vietnam', 'academia_ww2', config('odin.server'),
            ]))],
            'operativo_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $event = $data['operativo_id'] ?? null;
        if ($event !== null) {
            abort_unless($this->eligibleEvents()->where('e.id', $event)->exists(), 404);
        }
        return $this->schedule($file, $data['servidor_id'], $event, $request->user()->id,
            $request->user()->hasRole('admin'));
    }

    /** All events accepted by manual RPT import, regardless of event status or date. */
    public function events(Request $request)
    {
        $this->authorizeImport($request);

        $events = $this->eligibleEvents()->orderByDesc('e.date')->orderByDesc('e.id')
            ->get(['e.id', 'e.name', 'e.date'])->map(fn ($event) => [
                'id' => (int) $event->id,
                'name' => $event->name,
                'date' => $event->date === null ? null : \Carbon\CarbonImmutable::parse($event->date, config('app.timezone'))->format('d/m/Y H:i'),
            ]);

        return response()->json(['data' => $events])->header('Cache-Control', 'no-store');
    }

    private function eligibleEvents(): \Illuminate\Database\Query\Builder
    {
        $platforms = Platform::query()->get(['id', 'name'])->filter(fn ($p) => $p->isArma3())->pluck('id')->all();

        return DB::table('events as e')->join('activities as a', 'a.id', '=', 'e.activity_id')
            ->whereNull('e.deleted_at')->whereNull('a.deleted_at')->whereIn('a.platform_id', $platforms);
    }

    /** Original Windows collector protocol: Bearer token + multipart session, profile and mission. */
    public function storeServer(Request $request)
    {
        $this->authorizeServer($request);
        $file = $this->checkUpload($request);
        $data = $request->validate([
            'rpt' => ['required', 'file', 'max:'.config('odin.max_rpt_kib', 65536)],
            'odin_session_id' => ['required', 'string', 'max:96', 'regex:/^\d+(?:-\d+)*$/D'],
            'profile' => ['required', 'string', 'max:160'],
            'mission_name' => ['nullable', 'string', 'max:255'],
        ]);
        return $this->schedule($file, config('odin.server'), null, null, false, [
            'source_profile' => $data['profile'], 'expected_session_id' => $data['odin_session_id'],
            'mission_name' => $data['mission_name'] ?? null,
        ]);
    }

    private function checkUpload(Request $request): ?UploadedFile
    {
        $file = $request->file('rpt');
        if ($file !== null) {
            abort_unless($file instanceof UploadedFile, 422);
            abort_if(in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true), 413);
            abort_unless($file->isValid(), 422);
            abort_if($file->getSize() > (int) config('odin.max_rpt_kib', 65536) * 1024, 413);
            if (! preg_match('/\.(?:rpt(?:\.gz)?|txt)$/iD', $file->getClientOriginalName())) {
                throw ValidationException::withMessages(['rpt' => 'Selecciona un archivo RPT, TXT o RPT.GZ.']);
            }
        }
        return $file;
    }

    private function schedule(UploadedFile $file, string $server, ?int $event, ?int $userId, bool $admin, array $metadata = [])
    {
        $serverImport = $metadata !== [];
        if (str_ends_with(strtolower($file->getClientOriginalName()), '.gz')) {
            $probe = fopen($file->getRealPath(), 'rb');
            try { $signature = fread($probe, 2); } finally { fclose($probe); }
            if ($signature !== "\x1f\x8b") { throw ValidationException::withMessages(['rpt' => 'El archivo no contiene un gzip válido.']); }
        }
        try {
            $hash = OdinRptFile::uploadHash($file->getRealPath(), min(OdinRptParser::MAX_BYTES,
                (int) config('odin.max_expanded_rpt_kib', 131072) * 1024));
        } catch (\DomainException $error) {
            throw ValidationException::withMessages(['rpt' => $error->getMessage()]);
        }
        if ($serverImport && \App\Services\Odin\OdinLaunchPolicy::strict()) {
            try {
                $session = OdinRptFile::sessionStart($file->getRealPath(), $metadata['expected_session_id']);
                app(\App\Services\Odin\OdinLaunchPolicy::class)->importLaunch((object) ['server_id'=>$server, 'source_profile'=>$metadata['source_profile']], $session);
            } catch (\DomainException|\InvalidArgumentException $error) {
                throw ValidationException::withMessages(['rpt' => $error->getMessage()]);
            }
        }
        if (\App\Services\Odin\OdinArchive::enabled()) {
            abort_unless(\App\Services\Odin\OdinArchive::room((int)$file->getSize()),507,'Espacio insuficiente para recibir ODIN.');
        }
        $id = (string) Str::uuid();
        $disk = Storage::disk('odin');
        $path = 'imports/'.$id.'.rpt'; // Original bytes, possibly gzip; never public.
        $stream = fopen($file->getRealPath(), 'rb');
        try { abort_unless($disk->put($path, $stream), 503); }
        finally { if (is_resource($stream)) { fclose($stream); } }
        try {
            $row = DB::transaction(function () use ($id, $server, $hash, $event, $userId, $admin, $metadata, $serverImport) {
                DB::table('odin_imports')->insertOrIgnore([
                    'id' => $id, 'server_id' => $server, 'sha256' => $hash,
                    'operation_id' => $event, 'uploaded_by' => $userId,
                    'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
                ] + $metadata);
                $row = DB::table('odin_imports')->where('server_id', $server)->where('sha256', $hash)->lockForUpdate()->first();
                abort_unless($row, 503);
                if ($serverImport) {
                    abort_if(($row->expected_session_id ?? null) !== null
                        && $row->expected_session_id !== $metadata['expected_session_id'], 422);
                    abort_if(($row->source_profile ?? null) !== null && $row->source_profile !== $metadata['source_profile'], 422);
                    if (($row->source_profile ?? null) === null) {
                        // As in the original importer, recognize a collector copy already received manually.
                        // Re-evaluate an already processed manual copy with the authenticated scope.
                        // Do not change a running job; subsequent collector receipts can recover it.
                        if ($row->status === 'procesando') { abort(409, 'Importación manual en curso; reintenta.'); }
                        if ($row->status === 'lista') { $metadata['status'] = 'pendiente'; $row->status = 'pendiente'; }
                        DB::table('odin_imports')->where('id', $row->id)->update($metadata);
                        $row->source_profile = $metadata['source_profile'];
                    }
                } else {
                    abort_unless(($admin || ($row->uploaded_by !== null && (int) $row->uploaded_by === $userId))
                        && (string) $row->operation_id === (string) $event, 404);
                }
                return $row;
            }, 3);
        } catch (\Throwable $error) {
            $disk->delete($path);
            throw $error;
        }
        $created = $row->id === $id;
        if (! $created) { $disk->delete($path); }
        $id = $row->id;
        if ($created && $serverImport) {
            app(AuditLogger::class)->automaticReceipt('odin_server_import_received', [
                'import_id' => $id, 'server_id' => $server, 'session_id' => $metadata['expected_session_id'],
                'profile' => $metadata['source_profile'], 'title' => $metadata['mission_name'], 'result' => 'recibida',
            ], 'odin-collector');
        } elseif ($created) {
            app(AuditLogger::class)->action('odin_manual_import_received', [
                'import_id' => $id, 'server_id' => $server, 'event_id' => $event,
                'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())), 'result' => 'recibida',
            ]);
        }
        if ($row->status === 'pendiente') {
            // A repeated receipt can requeue a pending import after a queue outage; the job claims it atomically.
            try { ProcessOdinImport::dispatch($id); }
            catch (\Throwable $error) { report($error); abort(503); }
        }
        $row = DB::table('odin_imports')->where('id', $id)->first();
        return response()->json(['id' => $id, 'estado' => $row->status,
            'status_url' => route('odin.imports.show', ['id' => $id], false)], 202)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $id)
    {
        $server = $request->bearerToken() !== null;
        if ($server) { $this->authorizeServer($request); }
        else {
            abort_unless($request->user(), 401);
            $this->authorizeImport($request);
        }
        $row = DB::table('odin_imports')->where('id', $id)->first();
        abort_unless($row && ($server
            ? $row->server_id === config('odin.server') && ($row->source_profile ?? null) !== null
            : ($request->user()->hasRole('admin') || ($row->uploaded_by !== null && (int) $row->uploaded_by === (int) $request->user()->id))), 404);
        $messages = json_decode($row->messages ?? '{}', true);
        $ids = $server ? ($messages['recordings'] ?? [])
            : (new OdinCatalog)->query($request->user())->whereIn('r.id', $messages['recordings'] ?? [])->pluck('r.id')->all();
        return response()->json(['id' => $id, 'estado' => $row->status, 'grabaciones' => $ids,
            'mensajes' => $messages['warnings'] ?? [], 'mensaje' => implode(' ', $messages['warnings'] ?? [])])->header('Cache-Control', 'no-store');
    }

    private function authorizeImport(Request $request): void
    {
        abort_unless(OdinCatalog::canView($request->user()), 404);
        abort_unless(OdinCatalog::permitted($request->user(), 'import'), 403);
    }

    private function authorizeServer(Request $request): void
    {
        abort_unless(config('odin.enabled'), 404);
        $hash = config('odin.import_token_hash');
        $token = $request->bearerToken();
        abort_unless(is_string($hash) && preg_match('/^[a-f0-9]{64}$/D', $hash)
            && is_string($token) && $token !== '' && hash_equals($hash, hash('sha256', $token)), 401);
        abort_unless(is_string(config('odin.server')) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', config('odin.server')), 503);
    }
}
