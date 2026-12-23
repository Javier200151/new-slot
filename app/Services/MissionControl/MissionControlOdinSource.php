<?php

namespace App\Services\MissionControl;

use App\Models\Activity;
use App\Models\Campaign;
use App\Support\ActivityPbo;
use Illuminate\Support\Collection;

/**
 * Enriches a Mission Control folder entry with its real website activity.
 * The agent remains the only authority for what PBO is launchable.
 * A duplicate/uncertain ownership never enables ODIN by guessing.
 */
final class MissionControlOdinSource
{
    public static function resolve(array $mission): ?Activity
    {
        $pbo = self::folderFilename($mission);
        if ($pbo === null) { return null; }

        // Older activities may have only the basename in `pbo`, and persistent
        // campaigns can own the shared path. Requiring pbo_path rejected both.
        $candidates = Activity::query()
            ->where(function ($query) use ($pbo): void {
                $query->whereRaw('LOWER(pbo) = ?', [strtolower($pbo)])
                    ->orWhere('pbo_path', 'like', '%/'.$pbo);
            })
            ->get(['id','name','campaign_id','activity_type_id','platform_id','pbo','pbo_path','odin_enabled','addons']);

        $exact = $candidates->filter(static fn (Activity $activity): bool =>
            (is_string($activity->pbo) && strcasecmp($activity->pbo, $pbo) === 0)
            || (is_string($activity->pbo_path) && strcasecmp(basename($activity->pbo_path), $pbo) === 0));

        if ($exact->count() === 1) { return $exact->first(); }
        if ($exact->count() > 1) { return self::persistentCampaignOwner($exact, $pbo); }

        // The shared PBO may be stored only on a persistent Campaign after
        // migration. Look up that source without matching unrelated campaigns.
        $campaigns = Campaign::query()->where('persistent', true)
            ->where(function ($query) use ($pbo): void {
                $query->whereRaw('LOWER(pbo) = ?', [strtolower($pbo)])
                    ->orWhere('pbo_path', 'like', '%/'.$pbo);
            })->get(['id','pbo','pbo_path','pbo_migrated_from_activity_id']);
        if ($campaigns->count() !== 1) { return null; }
        $campaign = $campaigns->first();
        if (! self::samePbo($campaign, $pbo)) { return null; }
        return self::campaignActivity($campaign);
    }

    public static function folderFilename(array $mission): ?string
    {
        $id = $mission['id'] ?? null;
        if (! is_string($id) || ! str_starts_with($id, 'archivo:')) { return null; }
        // Mission Control may already include 'actividad' for a folder entry.
        // This metadata is NOT evidence that its PBO was resolved: always verify
        // the exact filename against the website's real PBO ownership.
        $pbo = $mission['archivo']['pbo'] ?? null;
        return is_string($pbo) && ActivityPbo::validFilename($pbo)
            && $id === 'archivo:'.$pbo ? $pbo : null;
    }

    private static function samePbo(object $model, string $pbo): bool
    {
        return (is_string($model->pbo) && strcasecmp($model->pbo, $pbo) === 0)
            || (is_string($model->pbo_path) && strcasecmp(basename($model->pbo_path), $pbo) === 0);
    }

    /** @param Collection<int,Activity> $candidates */
    private static function persistentCampaignOwner(Collection $candidates, string $pbo): ?Activity
    {
        $ids = $candidates->pluck('campaign_id')->filter()->unique();
        if ($ids->count() !== 1 || $candidates->contains(fn (Activity $a): bool => ! $a->campaign_id)) {
            return null;
        }
        $campaign = Campaign::query()->whereKey($ids->first())->where('persistent', true)->first();
        if (! $campaign || ! self::samePbo($campaign, $pbo)) { return null; }
        return self::campaignActivity($campaign, $candidates);
    }

    /** @param Collection<int,Activity>|null $candidates */
    private static function campaignActivity(Campaign $campaign, ?Collection $candidates = null): ?Activity
    {
        $candidates ??= Activity::query()->where('campaign_id', $campaign->id)
            ->get(['id','name','campaign_id','activity_type_id','platform_id','pbo','pbo_path','odin_enabled','addons']);
        if ($candidates->isEmpty()) { return null; }
        $main = $campaign->pbo_migrated_from_activity_id;
        if ($main) {
            $source = $candidates->firstWhere('id', (int) $main);
            if ($source) { return $source; }
        }
        // If a former source is not known, only an unambiguous single activity
        // may supply its ODIN setting. Never select a random campaign mission.
        return $candidates->count() === 1 ? $candidates->first() : null;
    }

    /** Kept for the earlier exact-owner contract tests. */
    public static function uniqueOwner(iterable $candidates, string $pbo): ?Activity
    {
        $owner = null;
        foreach ($candidates as $candidate) {
            if (! $candidate->pbo_path || ! is_string($candidate->pbo)
                || $candidate->pbo !== $pbo) { continue; }
            if ($owner !== null) { return null; }
            $owner = $candidate;
        }
        return $owner;
    }
}
