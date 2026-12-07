<?php

namespace App\Http\Controllers;

use App\Services\Odin\OdinCatalog;
use App\Services\Odin\OdinMapAssets;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

final class OdinMapController extends Controller
{
    public function manifest(Request $request, string $world)
    {
        abort_unless(OdinCatalog::canView($request->user()), 404);
        $map = OdinMapAssets::find($world);
        abort_unless($map, 404);
        try { $manifest = OdinMapAssets::manifest($map); }
        catch (\InvalidArgumentException) { abort(404); }
        return response()->json($manifest)->header('Cache-Control', 'private, no-store');
    }

    public function layer(Request $request, string $world, string $layer)
    {
        abort_unless(OdinCatalog::canView($request->user()), 404);
        $map = OdinMapAssets::find($world);
        $field = OdinMapAssets::LAYERS[$layer]['field'] ?? null;
        abort_unless($map && $field, 404);
        $path = OdinMapAssets::availablePath($map->{$field}, 'webp');
        abort_unless($path, 404);
        $disk = Storage::disk('odin');
        try { OdinMapAssets::validateImage($disk->path($path)); }
        catch (\InvalidArgumentException) { abort(404); }
        // BinaryFileResponse streams without loading an entire large WebP into PHP memory.
        return response()->file($disk->path($path), [
            'Content-Type' => 'image/webp', 'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
