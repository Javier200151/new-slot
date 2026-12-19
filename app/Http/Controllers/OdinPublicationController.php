<?php

namespace App\Http\Controllers;

use App\Services\Odin\OdinCatalog;
use App\Services\Odin\OdinPublicationService;
use App\Services\Odin\OdinViewer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class OdinPublicationController extends Controller
{
    public function approve(Request $request, OdinCatalog $catalog, OdinPublicationService $service, string $uuid)
    {
        $row = $this->recording($request, $catalog, $uuid);
        $data = $request->validate([
            'rpt' => ['required', 'file', 'max:'.config('odin.max_rpt_kib', 65536)],
            'title' => ['required', 'string', 'max:255'],
            'reviewed' => ['accepted'],
        ]);
        // A reviewed copy must be explicitly supplied; never publish an original automatically.
        abort_unless(preg_match('/\.(?:rpt(?:\.gz)?|txt)$/iD', $data['rpt']->getClientOriginalName()), 422);
        try { $id = $service->approve($row, $data['rpt']->getRealPath(), $data['title'], $request->user()->id); }
        catch (\DomainException|\InvalidArgumentException $error) {
            throw \Illuminate\Validation\ValidationException::withMessages(['rpt' => $error->getMessage()]);
        }
        app(\App\Services\AuditLogger::class)->action('odin_publication_approved', ['recording_id' => $uuid, 'publication_id' => $id, 'title' => $data['title']]);
        return response()->json(['id' => $id], 201)->header('Cache-Control', 'no-store');
    }

    public function createLink(Request $request, OdinCatalog $catalog, string $uuid)
    {
        $row = $this->recording($request, $catalog, $uuid);
        $data = $request->validate(['expires_at' => ['nullable', 'date', 'after:now']]);
        $publication = DB::table('odin_publications')->where('recording_id', $row->id)
            ->where('revision_id', $row->revision_id)->orderByDesc('created_at')->orderByDesc('id')->first();
        abort_unless($publication, 409);
        $id = (string) Str::uuid();
        $token = bin2hex(random_bytes(32));
        $expires = isset($data['expires_at']) ? \Carbon\CarbonImmutable::parse($data['expires_at'])->utc() : null;
        DB::table('odin_links')->insert([
            'id' => $id, 'publication_id' => $publication->id, 'token_hash' => hash('sha256', $token),
            'created_by' => $request->user()->id, 'expires_at' => $expires?->format('Y-m-d H:i:s'),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        app(\App\Services\AuditLogger::class)->action('odin_public_link_created', ['recording_id' => $uuid, 'link_id' => $id, 'expires_at' => $expires?->toIso8601ZuluString()]);
        return response()->json(['id' => $id, 'url' => route('odin.public.show', ['token' => $token], false), 'expires_at' => $expires?->toIso8601ZuluString()], 201)->header('Cache-Control', 'no-store');
    }

    public function links(Request $request, OdinCatalog $catalog, string $uuid)
    {
        $row = $this->recording($request, $catalog, $uuid);
        $links = DB::table('odin_links as l')->join('odin_publications as p', 'p.id', '=', 'l.publication_id')
            ->where('p.recording_id', $row->id)->orderByDesc('l.created_at')->limit(100)
            ->get(['l.id', 'p.title', 'l.created_at', 'l.expires_at', 'l.revoked_at']);
        return response()->json(['data' => $links])->header('Cache-Control', 'no-store');
    }

    public function revoke(Request $request, OdinCatalog $catalog, string $id)
    {
        $this->authorizePublish($request);
        $link = DB::table('odin_links as l')->join('odin_publications as p', 'p.id', '=', 'l.publication_id')
            ->where('l.id', $id)->first(['p.recording_id']);
        abort_unless($link, 404);
        $this->recording($request, $catalog, $link->recording_id);
        if (DB::table('odin_links')->where('id', $id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()])) {
            app(\App\Services\AuditLogger::class)->action('odin_public_link_revoked', ['recording_id' => $link->recording_id, 'link_id' => $id]);
        }
        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function publicPage(string $token)
    {
        $row = $this->publicRecording($token);
        return OdinViewer::render(['public' => true, 'title' => $row->title,
            'odinMode' => \App\Services\Odin\OdinReplayMode::normalize($row->odin_mode ?? null)]);
    }

    public function publicContent(string $token)
    {
        $row = $this->publicRecording($token);
        $disk = Storage::disk('odin');
        $path = 'publications/'.$row->id.'.rpt';
        abort_unless($disk->exists($path), 404);
        return response()->stream(function () use ($disk, $path, $row): void {
            $stream = \App\Services\Odin\OdinRptFile::open($disk->path($path));
            if (! is_resource($stream)) { return; }
            try { \App\Services\Odin\OdinReplayMode::stream($stream, $row->odin_mode ?? null); }
            finally { fclose($stream); }
        }, 200, [
            'Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }

    private function publicRecording(string $token): object
    {
        abort_unless(OdinCatalog::canView(request()->user()) && config('odin.publication_enabled'), 404);
        $query = DB::table('odin_links as l')->join('odin_publications as p', 'p.id', '=', 'l.publication_id')
            ->join('odin_recordings as r', 'r.id', '=', 'p.recording_id')->where('r.is_hidden', false)
            ->where('l.token_hash', hash('sha256', $token))->whereNull('l.revoked_at')
            ->where(fn ($q) => $q->whereNull('l.expires_at')->orWhere('l.expires_at', '>', now()->utc()->format('Y-m-d H:i:s')))
            ;
        if (\App\Services\Odin\OdinLaunchPolicy::strict()) { $query->where('r.policy_blocked', false); }
        $query->addSelect(['p.id', 'p.title']);
        if (\Illuminate\Support\Facades\Schema::hasColumn('odin_recordings', 'operation_id')
            && \Illuminate\Support\Facades\Schema::hasColumn('activities', 'odin_mode')) {
            $query->selectRaw('(SELECT a.odin_mode FROM events e JOIN activities a ON a.id=e.activity_id WHERE e.id=r.operation_id LIMIT 1) AS odin_mode');
        } else {
            $query->selectRaw("'tactical' AS odin_mode");
        }
        $row = $query->first();
        abort_unless($row, 404);
        return $row;
    }

    private function recording(Request $request, OdinCatalog $catalog, string $uuid): object
    {
        $this->authorizePublish($request);
        $row = $catalog->query($request->user())->where('r.id', $uuid)->first();
        abort_unless($row, 404);
        return $row;
    }

    private function authorizePublish(Request $request): void
    {
        abort_unless(OdinCatalog::canView(request()->user()) && config('odin.publication_enabled'), 404);
        abort_unless(OdinCatalog::permitted($request->user(), 'import'), 403);
    }
}
