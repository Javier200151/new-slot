<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Services\EventOrbatMarkingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventOrbatMarkingController extends Controller
{
    public function download(Event $event, \App\Services\EventOrbatPdfService $pdf, EventOrbatMarkingService $service): \Illuminate\Http\Response
    {
        $document = $pdf->generate($event, $service);
        return response($document, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="squad-alpha-orbat-'.$event->id.'.pdf"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function update(Request $request, Event $event, EventOrbatMarkingService $service): JsonResponse
    {
        $validated = $request->validate([
            'group' => ['required', 'string', 'max:191'],
            'second_in_command' => ['nullable', 'string', 'max:191'],
            'custom_title' => ['nullable', 'string', 'max:80'],
            'color_team_titles' => ['sometimes', 'array'],
            'color_team_titles.*' => ['nullable', 'string', 'max:80'],
            'color_order' => ['sometimes', 'array', 'size:5'],
            'color_order.*' => ['required', 'string', 'distinct', 'in:white,green,yellow,red,blue'],
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*.slot_key' => ['required', 'string', 'max:191'],
            'items.*.number' => ['present', 'nullable', 'integer', 'min:1', 'max:999'],
            'items.*.color' => ['required', 'in:white,green,yellow,red,blue'],
        ]);

        $changed = $service->save(
            $event,
            $request->user(),
            $validated['group'],
            $validated['items'],
            $validated['second_in_command'] ?? null,
            $validated['custom_title'] ?? null,
            $validated['color_team_titles'] ?? null,
            $validated['color_order'] ?? null,
        );

        if ($changed) app(\App\Services\OrbatRealtime::class)->changed($event->id);

        return response()->json([
            'saved' => true,
            'changed' => $changed,
            'updated_by' => $changed ? $request->user()->nick : null,
            'updated_at' => $changed ? now()->format('d/m/Y H:i') : null,
            'message' => $changed ? 'Numeraciones y colores guardados.' : 'No hay cambios que guardar.',
        ])->header('Cache-Control', 'no-store');
    }
}
