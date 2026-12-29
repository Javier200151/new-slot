<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Addon;

/** One authoritative catalog resolution for public API, launch requests and the panel. */
final class ActivityAddons
{
    /** @return list<int> */
    public static function ids(Activity $activity): array
    {
        if ($activity->platform?->isReforger() || ! ($activity->activityType?->usesAddons() ?? true)) {
            return [];
        }

        return array_values(array_unique(array_filter(
            array_map('intval', (array) ($activity->addons['addon_ids'] ?? [])),
            static fn (int $id): bool => $id > 0,
        )));
    }

    /** Current usable IDs; ids() deliberately retains the original historical selection. */
    public static function activeIds(Activity $activity): array
    {
        $ids = self::ids($activity);
        if ($ids === []) { return []; }
        $active = Addon::query()->whereIn('id', $ids)->where('active', true)->pluck('id')->map('intval')->all();
        return array_values(array_intersect($ids, $active));
    }

    /** @return list<string> Names in the exact catalog spelling, alphabetically sorted. */
    public static function names(Activity $activity): array
    {
        $ids = self::ids($activity);
        if ($ids === []) { return []; }
        return Addon::query()->whereIn('id', $ids)->where('active', true)->orderBy('name')->pluck('name')->all();
    }

    /** Resolve the exact catalog names for a page of activities in one query. */
    public static function namesForActivities(iterable $activities): array
    {
        $byActivity = [];
        $allIds = [];
        foreach ($activities as $activity) {
            $ids = self::ids($activity);
            $byActivity[(int) $activity->id] = array_fill_keys($ids, true);
            foreach ($ids as $id) { $allIds[$id] = true; }
        }
        $catalog = $allIds === [] ? collect() : Addon::query()
            ->whereIn('id', array_keys($allIds))->where('active', true)->orderBy('name')->pluck('name', 'id');
        $result = [];
        foreach ($byActivity as $id => $ids) {
            $result[$id] = $catalog->filter(fn ($name, $key) => isset($ids[$key]))->values()->all();
        }
        return $result;
    }

    /** @return list<int> IDs that refer to deleted catalog entries. */
    public static function missingIds(Activity $activity): array
    {
        $ids = self::ids($activity);
        if ($ids === []) { return []; }
        $existing = Addon::query()->whereIn('id', $ids)->pluck('id')->map('intval')->all();
        return array_values(array_diff($ids, $existing));
    }
}
