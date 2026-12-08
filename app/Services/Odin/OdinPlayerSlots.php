<?php

namespace App\Services\Odin;

use App\Models\Event;
use App\Models\SlotType;

final class OdinPlayerSlots
{
    /** Only the visible ORBAT of the associated event, never another occurrence. */
    public function forEvent(?int $eventId): array
    {
        if ($eventId === null) { return []; }
        $event = Event::query()->find($eventId);
        if (! $event || empty($event->orbat['groups'])) { return []; }
        $event->load(['eventStatus', 'activity.activityType', 'slots.user', 'slots.ally']);
        if (! $event || ! $event->activity || ! in_array(strtoupper(trim((string) $event->eventStatus?->name)), ['ACTIVO', 'FINALIZADO', 'CANCELADO'], true)
            || ! ($event->activity->activityType?->usesOrbat() ?? true)) { return []; }
        $assignments = $event->slots->keyBy('slot_key');
        $groups = $event->orbat['groups'] ?? [];
        $types = SlotType::query()->whereIn('id', collect($groups)->flatMap(fn ($group) => $group['slots'] ?? [])->pluck('slot_type_id')->filter()->unique()->values())->get()->keyBy('id');
        $result = [];
        foreach ($groups as $group) {
            if (! ($group['visible'] ?? true)) { continue; }
            foreach ($group['slots'] ?? [] as $slot) {
                if (! ($slot['visible'] ?? true) || empty($slot['slot_key'])) { continue; }
                $assignment = $assignments->get($slot['slot_key']);
                $nick = trim((string) $assignment?->user?->nick);
                if ($nick === '' && $assignment?->ally && filled($assignment->ally_nickname)) {
                    $nick = '['.$assignment->ally->name.'] '.trim($assignment->ally_nickname);
                }
                $name = trim((string) ($slot['name'] ?? ''));
                if ($nick === '' || $name === '') { continue; }
                $type = $types->get($slot['slot_type_id'] ?? null);
                $result[] = [
                    'nick' => $nick,
                    'group' => (string) ($group['name'] ?? ''),
                    'name' => $name,
                    'type' => $type?->name,
                    'icon' => filled($type?->image) ? '/storage/'.ltrim($type->image, '/') : null,
                ];
            }
        }
        return $result;
    }
}
