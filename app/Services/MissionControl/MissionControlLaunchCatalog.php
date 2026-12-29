<?php

namespace App\Services\MissionControl;

use App\Models\Activity;
use App\Models\Campaign;
use App\Models\Event;
use App\Support\ActivityAddons;
use App\Support\PublicActivityPbo;
use Illuminate\Support\Carbon;

/** Private launcher catalogue. Never use public-event visibility to decide launch eligibility. */
final class MissionControlLaunchCatalog
{
    public static function nextEvent(Activity $activity): ?Event
    {
        return Event::query()->with('eventStatus')
            ->where('activity_id', $activity->id)
            ->where('date', '>=', now('Europe/Madrid'))
            ->whereHas('eventStatus', static fn ($q) => $q->whereIn('name', ['ACTIVO', 'BORRADOR']))
            ->orderBy('date')->orderBy('id')->first();
    }

    /** @return array<string,mixed>|null Null means there is no uploaded/synced PBO. */
    public static function entry(Activity $activity): ?array
    {
        $activity->loadMissing(['campaign', 'pboExport']);
        $campaign = $activity->campaign;
        $persistent = (bool) ($campaign?->persistent);
        if ($persistent) {
            $pboName = is_string($campaign?->pbo) ? trim($campaign->pbo) : '';
            // A persistent campaign's PBO is owned by Campaign, not Activity.
            if ($pboName === '' || ! \App\Support\ActivityPbo::validFilename($pboName)) {
                return null;
            }
        } else {
            $pbo = PublicActivityPbo::forActivity($activity);
            if (empty($pbo['pbo_subido']) || empty($pbo['pbo_sincronizado_windows']) || empty($pbo['pbo_nombre'])) {
                return null;
            }
            $pboName = $pbo['pbo_nombre'];
        }
        $source = CampaignLaunchConfiguration::source($activity);
        $event = $persistent ? CampaignLaunchConfiguration::nextEvent($source) : self::nextEvent($activity);
        return [
            'id' => (int) $activity->id,
            'nombre' => (string) $activity->name,
            'pbo' => $pboName,
            'addons' => ActivityAddons::names($source),
            'odin' => (bool) $source->odin_enabled,
            'ocap' => (bool) $activity->ocap,
            'campana' => $persistent ? ['id' => (int) $campaign->id, 'nombre' => (string) $campaign->name, 'persistente' => true] : null,
            'evento_proximo' => $event ? [
                'id' => (int) $event->id,
                'nombre' => (string) $event->name,
                'fecha' => $event->date?->toIso8601String(),
                'estado' => (string) $event->eventStatus?->name,
            ] : null,
        ];
    }
}
