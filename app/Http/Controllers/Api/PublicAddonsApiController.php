<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Addon;
use App\Support\PublicApiData as Api;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicAddonsApiController extends Controller
{
    private function query()
    {
        return Addon::query()->where('active', true)->with(['dependencies', 'dependents']);
    }

    private function row(Addon $addon): array
    {
        return [
            'id' => (int) $addon->id,
            'nombre' => $addon->name,
            'obligatorio' => (bool) $addon->mandatory,
            'dependencias' => $addon->dependencies->sortBy('name')->pluck('name')->values()->all(),
            'requerido_por' => $addon->dependents->where('active', true)->sortBy('name')->pluck('name')->values()->all(),
            'dependencias_externas' => array_values($addon->external_dependencies ?? []),
        ];
    }

    public function index(Request $request): JsonResponse
    {
        $request->validate(Api::pageRules());
        return Api::pagination($request, $this->query()->orderBy('name')->orderBy('id'), fn (Addon $addon) => $this->row($addon));
    }

    public function show(int $id): JsonResponse
    {
        return Api::one($this->row($this->query()->findOrFail($id)));
    }
}
