<?php

namespace App\Http\Controllers;

use App\Services\Odin\OdinCatalog;
use App\Services\Odin\OdinRptParser;
use App\Services\Odin\OdinViewer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

final class OdinPublicationController extends Controller
{
    public function approve(Request $request, OdinCatalog $catalog, OdinRptParser $parser, string $uuid)
    {
        $row = $this->recording($request, $catalog, $uuid);
        $data = $request->validate([
            'rpt' => ['required', 'file', 'max:16384', 'extensions:rpt,txt'],
            'title' => ['required', 'string', 'max:255'],
            'reviewed' => ['accepted'],
        ]);
        // An explicitly reviewed copy, never an implicit copy of a private revision.
        $result = $parser->parse(file_get_contents($data['rpt']->getRealPath()));
        abort_unless(count($result['sessions']) === 1 && $result['skipped'] === 0
            && $result['sessions'][0]['id'] === $row->odin_session_id, 422);
        $s = $result['sessions'][0];
        $id = (string) Str::uuid();
        $disk = Storage::disk('odin');
        $path = 'publications/'.$id.'.rpt';
        abort_unless($disk->put($path, $s['content']), 503);
        try {
            DB::table('odin_publications')->insert([
                'id' => $id, 'recording_id' => $row->id, 'revision_id' => $row->revision_id,
                'approved_by' => $request->user()->id, 'title' => $data['title'],
                'sha256' => hash('sha256', $s['content']), 'created_at' => now(), 'updated_at' => now(),
            ]);
        } catch (\Throwable $e) { $disk->delete($path); throw $e; }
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
        DB::table('odin_links')->where('id', $id)->whereNull('revoked_at')->update(['revoked_at' => now(), 'updated_at' => now()]);
        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function publicPage(string $token)
    {
        $row = $this->publicRecording($token);
        return OdinViewer::render(['public' => true, 'title' => $row->title]);
    }

    public function publicContent(string $token)
    {
        $row = $this->publicRecording($token);
        $disk = Storage::disk('odin');
        $path = 'publications/'.$row->id.'.rpt';
        abort_unless($disk->exists($path), 404);
        return response()->stream(function () use ($disk, $path): void {
            $stream = $disk->readStream($path);
            if (! is_resource($stream)) { return; }
            try { fpassthru($stream); } finally { fclose($stream); }
        }, 200, [
            'Content-Type' => 'text/plain; charset=utf-8', 'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
        ]);
    }

    private function publicRecording(string $token): object
    {
        abort_unless(config('odin.enabled') && config('odin.publication_enabled'), 404);
        $row = DB::table('odin_links as l')->join('odin_publications as p', 'p.id', '=', 'l.publication_id')
            ->where('l.token_hash', hash('sha256', $token))->whereNull('l.revoked_at')
            ->where(fn ($q) => $q->whereNull('l.expires_at')->orWhere('l.expires_at', '>', now()->utc()->format('Y-m-d H:i:s')))
            ->first(['p.id', 'p.title']);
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
        abort_unless(config('odin.enabled') && config('odin.publication_enabled'), 404);
        abort_unless(OdinCatalog::permitted($request->user(), 'view') && OdinCatalog::permitted($request->user(), 'publish'), 403);
    }
}
