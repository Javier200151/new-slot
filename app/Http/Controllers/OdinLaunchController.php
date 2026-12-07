<?php

namespace App\Http\Controllers;

use App\Services\Odin\OdinLaunchPolicy;
use Illuminate\Http\Request;

final class OdinLaunchController extends Controller
{
    public function resolve(Request $request, OdinLaunchPolicy $policy)
    {
        abort_unless(config('odin.enabled') && config('odin.launch_enabled'), 404);
        $token = $request->bearerToken();
        abort_unless(OdinLaunchPolicy::configured(), 503);
        abort_unless(is_string($token) && strlen($token) <= 512 && hash_equals(config('odin.launch_token_hash'), hash('sha256', $token)), 401);
        abort_unless($request->isJson() && strlen($request->getContent()) <= 8192, 422);
        $data = $request->validate([
            'instance_id' => ['required', 'uuid'],
            'server_id' => ['required', 'string', 'max:80', 'regex:/\A[A-Za-z0-9._-]+\z/D'],
            'profile' => ['required', 'string', 'max:160'],
            'mission_name' => ['required', 'string', 'max:255'],
            'mission_source' => ['present', 'nullable', 'string', 'max:255'],
            'world_name' => ['required', 'string', 'max:100', 'regex:/\A[A-Za-z0-9_-]+\z/D'],
            'observed_at' => ['required', 'string', 'max:40'],
        ]);
        abort_unless($data['server_id'] === config('odin.server') && isset(OdinLaunchPolicy::profiles()[$data['profile']]), 403);
        abort_if(strtolower($data['instance_id']) === '00000000-0000-0000-0000-000000000000', 422);
        try { [$status, $body] = $policy->resolve($data); }
        catch (\InvalidArgumentException $e) { abort(422, 'Identidad de misión o fecha inválida.'); }
        return ($status === 204 ? response()->noContent() : response()->json($body ?? ['error' => 'ambiguous'], $status))
            ->header('Cache-Control', 'no-store');
    }
}
