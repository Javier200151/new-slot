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
                'viewerNick' => $request->user()?->nick,
                'canImport' => OdinCatalog::permitted($request->user(), 'import'),
                'canManageVisibility' => OdinCatalog::permitted($request->user(), 'manage-visibility'),
                'serverId' => config('odin.server'),
                'canPublish' => false,
                'canViewGlobal' => OdinCatalog::permitted($request->user(), 'view-global'),
                'csrf' => csrf_token(),
            ]);
        }
        return response()->view('odin.index', [
            'canImport' => OdinCatalog::permitted($request->user(), 'import'),
            'canPublish' => false,
            'canViewGlobal' => OdinCatalog::permitted($request->user(), 'view-global'),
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
            'data' => $page->getCollection()->map(fn ($row) => OdinCatalog::metadata($row))->values(),
            'next_page_url' => $page->nextPageUrl(),
        ])->header('Cache-Control', 'no-store');
    }

    public function recording(Request $request, OdinCatalog $catalog, string $uuid)
    {
        $row = $this->find($request, $catalog, $uuid);
        return response()->json(OdinCatalog::metadata($row) + [
            'player_slots' => app(\App\Services\Odin\OdinPlayerSlots::class)->forEvent($row->operation_id === null ? null : (int) $row->operation_id),
        ])->header('Cache-Control', 'no-store');
    }

    public function content(Request $request, OdinCatalog $catalog, string $uuid)
    {
        $row = $this->find($request, $catalog, $uuid);
        // Global is a permissioned view, never an activity configuration or client-controlled flag.
        $mode = $request->query('mode') === 'global' ? 'global' : 'tactical';
        if ($mode === 'global') {
            abort_unless(OdinCatalog::permitted($request->user(), 'view-global'), 403);
        }
        [$stream, $pending] = app(\App\Services\Odin\OdinArchive::class)->openRevision($row->revision_id);
        if ($pending) { return response()->json(['estado'=>'cargando','mensaje'=>'Cargando archivo desde el dedicado…'],202)->header('Cache-Control','no-store')->header('Retry-After','5'); }
        abort_unless(is_resource($stream),404);
        return response()->stream(function () use ($stream, $mode): void {
            try { \App\Services\Odin\OdinReplayMode::stream($stream, $mode); }
            finally { fclose($stream); }
        }, 200, ['Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function visibilityIndex(Request $request, OdinCatalog $catalog)
    {
        $query = $catalog->managementQuery($request->user());
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        if (! empty($data['from']) && ! empty($data['to']) && $data['from'] > $data['to']) {
            throw \Illuminate\Validation\ValidationException::withMessages(['to' => 'La fecha final debe ser posterior o igual a la inicial.']);
        }
        if (isset($data['q']) && trim($data['q']) !== '') {
            $term = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($data['q']))).'%';
            $query->whereRaw("LOWER(v.title) LIKE ? ESCAPE '!'", [$term]);
        }
        if (! empty($data['from'])) {
            $query->where('v.started_at', '>=', \Carbon\CarbonImmutable::parse($data['from'], 'Europe/Madrid')->startOfDay()->utc()->format('Y-m-d H:i:s'));
        }
        if (! empty($data['to'])) {
            $query->where('v.started_at', '<', \Carbon\CarbonImmutable::parse($data['to'], 'Europe/Madrid')->startOfDay()->addDay()->utc()->format('Y-m-d H:i:s'));
        }
        $page = $query->orderByDesc('v.started_at')->orderBy('r.id')->simplePaginate(25)->withQueryString();
        return response()->json([
            'data' => $page->getCollection()->map(fn ($row) => [
                'id' => $row->id, 'title' => $row->title,
                'started_at' => OdinCatalog::metadata($row)['started_at'],
                'hidden' => (bool) $row->is_hidden,
            ])->values(),
            'next_page_url' => $page->nextPageUrl(),
        ])->header('Cache-Control', 'no-store');
    }

    public function visibility(Request $request, OdinCatalog $catalog, string $uuid)
    {
        $this->authorizeView($request);
        abort_unless(OdinCatalog::permitted($request->user(), 'manage-visibility'), 403);
        $data = $request->validate(['hidden' => ['required', 'boolean']]);
        $row = $catalog->managementQuery($request->user())->where('r.id', $uuid)->first();
        abort_if($row === null, 404);
        $hidden = (bool) $data['hidden'];
        $changed = \Illuminate\Support\Facades\DB::table('odin_recordings')->where('id', $row->id)
            ->where('is_hidden', '!=', $hidden)->update(['is_hidden' => $hidden, 'updated_at' => now()]);
        if ($changed) {
            if ($hidden) {
                // Concealment removes this recording from the 10 protected RPTs immediately.
                // Evict the local bytes only when a verified Windows mirror is available.
                try {
                    app(\App\Services\Odin\OdinArchive::class)->pruneHidden(true, $row->id);
                } catch (\Throwable $e) {
                    report($e); // Scheduled archive maintenance retries safely.
                }
            }
            app(\App\Services\AuditLogger::class)->action($hidden ? 'odin_recording_hidden' : 'odin_recording_shown', [
                'recording_id' => $row->id, 'title' => $row->title, 'event_id' => $row->operation_id,
                'started_at' => $row->started_at, 'previous_hidden' => ! $hidden, 'hidden' => $hidden,
                'result' => 'aceptada',
            ]);
            // Recompute holders from persisted metrics; never restore or parse RPTs in this request.
            // If refresh fails, the scheduled statistics command will retry independently.
            try {
                app(\App\Services\Statistics\BadgeService::class)->refresh(true);
            } catch (\Throwable $e) {
                report($e);
            }
        }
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
