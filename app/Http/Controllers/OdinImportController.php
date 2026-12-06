<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessOdinImport;
use App\Models\Platform;
use App\Services\Odin\OdinCatalog;
use App\Services\Odin\OdinRptParser;
use App\Support\ActivityTypeAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class OdinImportController extends Controller
{
    public function store(Request $request)
    {
        $this->authorizeImport($request);
        $file = $request->file('rpt');
        if ($file) {
            abort_if(in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true), 413);
            abort_unless($file->isValid(), 422);
            abort_if($file->getSize() > OdinRptParser::MAX_BYTES, 413);
        }
        $data = $request->validate([
            'rpt' => ['required', 'file', 'max:16384', 'extensions:rpt,txt'],
            'servidor_id' => ['required', 'string', 'in:operativos,academia,academia_vietnam,academia_ww2'],
            'operativo_id' => ['nullable', 'integer', 'min:1'],
        ]);
        $event = $data['operativo_id'] ?? null;
        $admin = $request->user()->hasRole('admin');
        if ($event === null) {
            abort_unless($admin, 403);
        } else {
            $platforms = Platform::query()->get(['id', 'name'])->filter(fn ($p) => $p->isArma3())->pluck('id')->all();
            $types = $admin ? [] : ActivityTypeAccess::allowedTypeIds($request->user(), 'events', 'view');
            abort_unless(DB::table('events as e')->join('activities as a', 'a.id', '=', 'e.activity_id')
                ->where('e.id', $event)->whereNull('e.deleted_at')->whereNull('a.deleted_at')
                ->whereIn('a.platform_id', $platforms)->when(! $admin, fn ($q) => $q->whereIn('a.activity_type_id', $types))->exists(), 404);
        }
        $hash = hash_file('sha256', $file->getRealPath());
        $id = (string) Str::uuid();
        $disk = Storage::disk('odin');
        $stream = fopen($file->getRealPath(), 'rb');
        try {
            abort_unless($disk->put('imports/'.$id.'.rpt', $stream), 503);
        } finally { if (is_resource($stream)) { fclose($stream); } }
        try {
            $created = DB::table('odin_imports')->insertOrIgnore([
                'id' => $id, 'server_id' => $data['servidor_id'], 'sha256' => $hash,
                'operation_id' => $event, 'uploaded_by' => $request->user()->id,
                'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $e) {
            $disk->delete('imports/'.$id.'.rpt');
            throw $e;
        }
        if (! $created) {
            $disk->delete('imports/'.$id.'.rpt');
            $row = DB::table('odin_imports')->where('server_id', $data['servidor_id'])->where('sha256', $hash)->first();
            abort_unless($row && ($admin || $row->uploaded_by == $request->user()->id)
                && (string) $row->operation_id === (string) $event, 404);
            $id = $row->id;
        } else {
            try { ProcessOdinImport::dispatch($id); }
            catch (\Throwable $e) {
                DB::table('odin_imports')->where('id', $id)->where('status', 'pendiente')
                    ->update(['status' => 'error', 'updated_at' => now()]);
                report($e);
                abort(503);
            }
        }
        $row = DB::table('odin_imports')->where('id', $id)->first();
        return response()->json(['id' => $id, 'estado' => $row->status, 'status_url' => route('odin.imports.show', ['id' => $id], false)], 202)->header('Cache-Control', 'no-store');
    }

    public function show(Request $request, string $id)
    {
        $this->authorizeImport($request);
        $row = DB::table('odin_imports')->where('id', $id)->first();
        abort_unless($row && ($request->user()->hasRole('admin') || $row->uploaded_by == $request->user()->id), 404);
        $messages = json_decode($row->messages ?? '{}', true);
        $ids = (new OdinCatalog)->query($request->user())->whereIn('r.id', $messages['recordings'] ?? [])->pluck('r.id')->all();
        return response()->json(['id' => $id, 'estado' => $row->status, 'grabaciones' => $ids, 'mensajes' => $messages['warnings'] ?? []])->header('Cache-Control', 'no-store');
    }

    private function authorizeImport(Request $request): void
    {
        abort_unless(config('odin.enabled'), 404);
        abort_unless(OdinCatalog::permitted($request->user(), 'view') && OdinCatalog::permitted($request->user(), 'import'), 403);
    }
}
