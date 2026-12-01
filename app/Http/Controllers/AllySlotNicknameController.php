<?php

namespace App\Http\Controllers;

use App\Models\Event;
use App\Models\EventSlot;
use App\Support\AllyNicknameAccess;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AllySlotNicknameController extends Controller
{
    public function update(Request $request, Event $event, string $slotKey): RedirectResponse|JsonResponse
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($request, $event, $slotKey): void {
        $event = Event::query()->whereKey($event->id)->lockForUpdate()->firstOrFail();
        app(\App\Services\CommunityRouletteService::class)->assertEventUnlocked($event);
        // Nunca autorizar por un ally_id o evento aportado en el cuerpo de la petición.
        $slot = EventSlot::query()
            ->where('event_id', $event->getKey())
            ->where('slot_key', $slotKey)
            ->lockForUpdate()->firstOrFail();

        abort_unless($event->eventStatus?->name === 'ACTIVO', 403);
        abort_unless(AllyNicknameAccess::canEdit($request->user(), $slot), 403);

        $validated = $request->validate([
            'ally_nickname' => ['nullable', 'string', 'max:80'],
        ]);

        $slot->update([
            'ally_nickname' => trim((string) ($validated['ally_nickname'] ?? '')) ?: null,
        ]);

        });

        app(\App\Services\OrbatRealtime::class)->changed($event->id);
        if ($request->expectsJson()) {
            return app(PublicEventController::class)->orbatMutationResponse($event, ['success' => true, 'message' => 'Nombre de aliado actualizado.']);
        }

        return redirect()->to(route('events.show', $event) . '#orbat')
            ->with('status', 'Nombre de aliado actualizado.');
    }
}
