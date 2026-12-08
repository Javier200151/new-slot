<?php

namespace App\Http\Controllers;

use App\Services\Odin\OdinCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class OdinController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeView($request);
        if (\App\Services\Odin\OdinViewer::available()) {
            return \App\Services\Odin\OdinViewer::render([
                'public' => false,
                'canImport' => OdinCatalog::permitted($request->user(), 'import'),
                'canManageVisibility' => OdinCatalog::permitted($request->user(), 'manage-visibility'),
                'serverId' => config('odin.server'),
                'canPublish' => config('odin.publication_enabled') && OdinCatalog::permitted($request->user(), 'import'),
                'csrf' => csrf_token(),
            ]);
        }
        return response()->view('odin.index', [
            'canImport' => OdinCatalog::permitted($request->user(), 'import'),
            'canPublish' => OdinCatalog::permitted($request->user(), 'import'),
        ])->header('Cache-Control', 'no-store');
    }

    public function recordings(Request $request, OdinCatalog $catalog)
    {
        $this->authorizeView($request);
        $data = $request->validate(['operativo_id' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1']]);
        $query = $catalog->query($request->user());
        if (isset($data['operativo_id'])) { $query->where('r.operation_id', $data['operativo_id']); }
        $page = $query->orderByDesc('v.started_at')->orderBy('r.id')->simplePaginate(25)->withQueryString();
        return response()->json([
            'data' => $page->getCollection()->map(OdinCatalog::metadata(...))->values(),
            'next_page_url' => $page->nextPageUrl(),
        ])->header('Cache-Control', 'no-store');
    }

    public function recording(Request $request, OdinCatalog $catalog, string $uuid)
    {
        $row = $this->find($request, $catalog, $uuid);
        return response()->json(OdinCatalog::metadata($row))->header('Cache-Control', 'no-store');
    }

    public function content(Request $request, OdinCatalog $catalog, string $uuid)
    {
        $row = $this->find($request, $catalog, $uuid);
        $path = OdinCatalog::revisionPath($row->revision_id);
        $disk = Storage::disk('odin');
        abort_unless($disk->exists($path), 404);
        return response()->stream(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            if (! is_resource($stream)) { return; }
            try { fpassthru($stream); } finally { fclose($stream); }
        }, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function visibility(Request $request, OdinCatalog $catalog, string $uuid)
    {
        $this->authorizeView($request);
        abort_unless(OdinCatalog::permitted($request->user(), 'manage-visibility'), 403);
        $data = $request->validate(['hidden' => ['required', 'boolean']]);
        $row = $this->find($request, $catalog, $uuid);
        \Illuminate\Support\Facades\DB::table('odin_recordings')->where('id', $row->id)->update([
            'is_hidden' => (bool) $data['hidden'], 'updated_at' => now(),
        ]);
        return response()->json(['id' => $row->id, 'hidden' => (bool) $data['hidden']])->header('Cache-Control', 'no-store');
    }

    private function find(Request $request, OdinCatalog $catalog, string $uuid): object
    {
        $this->authorizeView($request);
        $row = $catalog->query($request->user())->where('r.id', $uuid)->first();
        abort_if($row === null, 404);
        return $row;
    }

    private function authorizeView(Request $request): void
    {
        abort_unless(OdinCatalog::canView($request->user()), 404);
    }
}
