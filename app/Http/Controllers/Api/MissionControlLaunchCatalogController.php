<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Services\MissionControl\MissionControlClient;
use App\Services\MissionControl\MissionControlLaunchCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** Signed, read-only catalogue intended for the Windows launcher, not the public API. */
final class MissionControlLaunchCatalogController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('mission_control.secret');
        $time = (string) $request->header('X-SQA-Timestamp', '');
        $nonce = (string) $request->header('X-SQA-Nonce', '');
        $signature = (string) $request->header('X-SQA-Signature', '');
        $valid = (bool) config('mission_control.enabled') && strlen($secret) >= 32
            && ctype_digit($time) && strlen($time) <= 12
            && abs(time() - (int) $time) <= 120
            && preg_match('/\A[a-f0-9]{32}\z/D', $nonce) === 1
            && preg_match('/\A[a-f0-9]{64}\z/D', $signature) === 1;
        if (! $valid) {
            return response()->json(['message' => 'No autorizado'], 401);
        }
        // Canonical HMAC path omits the query string (same rule as MissionControlClient).
        $path = '/api/mission-control/catalogo-actividades';
        $expected = MissionControlClient::signature($secret, $time, $nonce, 'GET', $path, '');
        if (! hash_equals($expected, $signature)) {
            return response()->json(['message' => 'No autorizado'], 401);
        }
        // Reject replayed requests; cache::add is atomic on the configured production store.
        if (! Cache::add('mission-control:catalog-nonce:'.$nonce, true, 180)) {
            return response()->json(['message' => 'Petición duplicada'], 409);
        }

        $params = $request->validate([
            'page' => 'sometimes|integer|min:1',
            'per_page' => 'sometimes|integer|min:1|max:100',
        ]);
        $page = Activity::query()->with(['campaign','pboExport'])
            ->where(function ($q): void {
                $q->whereNotNull('pbo_path')
                    ->orWhereHas('campaign', static fn ($campaign) => $campaign->where('persistent', true)->whereNotNull('pbo'));
            })
            ->orderBy('id')->paginate((int) ($params['per_page'] ?? 100), ['*'], 'page', (int) ($params['page'] ?? 1));
        $rows = $page->getCollection()->map(static fn (Activity $activity) => MissionControlLaunchCatalog::entry($activity))
            ->filter()->values()->all();
        return response()->json([
            'data' => $rows,
            'meta' => [
                'pagina_actual' => $page->currentPage(),
                'por_pagina' => $page->perPage(),
                'total_candidatas' => $page->total(),
                'ultima_pagina' => $page->lastPage(),
            ],
        ]);
    }
}
