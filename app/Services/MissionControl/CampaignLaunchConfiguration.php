<?php

namespace App\Services\MissionControl;

use App\Models\Activity;
use App\Models\Event;
use App\Support\ActivityAddons;
use App\Support\ActivityPbo;

/** Configuration of a persistent campaign, independent of the selected calendar event. */
final class CampaignLaunchConfiguration
{
    public static function source(Activity $activity): Activity
    {
        if (! $activity->campaign_id || ! $activity->campaign?->persistent) {
            return $activity;
        }

        return Activity::query()->where('campaign_id', $activity->campaign_id)
            ->orderByDesc('id')->firstOrFail();
    }

    public static function nextEvent(Activity $activity): ?Event
    {
        if (! $activity->campaign_id || ! $activity->campaign?->persistent) {
            return null;
        }

        return Event::query()->with('eventStatus')
            ->whereHas('activity', fn ($q) => $q->where('campaign_id', $activity->campaign_id))
            ->where('date', '>=', now('Europe/Madrid'))
            ->whereHas('eventStatus', fn ($q) => $q->whereIn('name', ['ACTIVO', 'BORRADOR']))
            ->orderBy('date')->orderBy('id')->first();
    }

    /** Only a positively identified registered campaign may use the signed persistent launch. */
    public static function forMission(array $mission, ?Activity $owner): ?Activity
    {
        if (! $owner || ! $owner->campaign_id || ! $owner->campaign?->persistent
            || ! is_array($mission['campana'] ?? null)) {
            return null;
        }
        $remote = $mission['campana'];
        $local = $owner->campaign;
        $pbo = $remote['pbo'] ?? null;
        if (! is_string($pbo) || ! ActivityPbo::validFilename($pbo)
            || ! is_string($local->pbo) || strcasecmp($pbo, $local->pbo) !== 0
            || (isset($remote['web_id']) && (int) $remote['web_id'] !== (int) $local->id)) {
            return null;
        }

        return self::source($owner);
    }

    public static function sameAddons(array $expected, array $reported): bool
    {
        $normalize = static function (array $names): array {
            $names = array_values(array_unique(array_map('mb_strtolower', array_filter($names, 'is_string'))));
            sort($names);
            return $names;
        };

        return $normalize($expected) === $normalize($reported);
    }

    public static function obsoleteAddonWarning(array $mission, array $expected): bool
    {
        $remote = $mission['campana'] ?? [];
        $warning = mb_strtolower((string) ($mission['aviso'] ?? ''));
        return ! empty($remote['faltan'])
            && ! self::sameAddons($expected, (array) ($remote['addons'] ?? []))
            && preg_match('/\b(?:addons?|mods?)\b/u', $warning) === 1;
    }

    public static function readyProfile(array $mission): bool
    {
        $remote = $mission['campana'] ?? [];
        return ! empty($remote['pbo_existe'])
            && (! empty($remote['progreso']) || ! empty($remote['nueva']));
    }

    /** No ordinary PBO/profile fields: the agent must load its persistent campaign. */
    public static function payload(Activity $source, Activity $identity, ?Event $event, array $actor, bool $stopAcademies, ?bool $odin): array
    {
        if (! $source->campaign?->persistent || (int) $source->campaign_id !== (int) $identity->campaign_id
            || ($event && (int) $event->activity_id !== (int) $identity->id)) {
            throw new MissionControlException('La actividad o el evento no pertenecen a la campaña.', 'campana_no_valida');
        }
        $addons = ActivityAddons::names($source);
        if ($addons === [] || ActivityAddons::missingIds($source) !== []) {
            throw new MissionControlException('Selecciona addons válidos en la última actividad de la campaña.', 'faltan_addons');
        }

        $payload = [
            'actividad' => ['id' => (int) $identity->id, 'nombre' => $identity->name],
            'actor' => $actor,
            'parar_academias' => $stopAcademies,
            'campana' => ['id' => (int) $source->campaign_id, 'nombre' => (string) $source->campaign->name],
            'addons' => $addons,
        ];
        if ($event) {
            $payload['evento'] = ['id' => (int) $event->id, 'nombre' => $event->name, 'fecha' => $event->date?->toIso8601String()];
        }
        if ($odin !== null) { $payload['odin'] = $odin; }
        return $payload;
    }
}
