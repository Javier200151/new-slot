<?php

namespace App\Support;

use Illuminate\Http\Request;

final class AuditRequestPolicy
{
    public static function actions(Request $request): array
    {
        if (! in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return [];
        }
        $route = $request->route();
        $name = $route?->getName() ?? '';
        if ($request->is('livewire*/update', 'livewire/update')) {
            $actions = [];
            // Never store snapshots, params, raw payloads or arbitrary property values.
            foreach (array_slice((array) $request->input('components', []), 0, 20) as $component) {
                foreach (array_slice((array) ($component['calls'] ?? []), 0, 30) as $call) {
                    $method = $call['method'] ?? '';
                    if (! is_string($method) || ! preg_match('/\A[A-Za-z][A-Za-z0-9_]{0,79}\z/D', $method)
                        || in_array($method, ['loadPanel','loadLogs','readLog','reloadAutoSettings','refresh','poll'], true)) {
                        continue;
                    }
                    $actions[] = $method;
                }
            }
            return array_values(array_unique($actions));
        }
        if (str_contains($name, 'preview') || $request->is('area/bbcode/vista-previa', 'livewire*/upload-file')) {
            return [];
        }
        return [$name !== '' ? $name : 'http_mutation'];
    }
}
