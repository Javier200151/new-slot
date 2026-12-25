<?php

namespace App\Services\MissionControl;

use App\Models\Activity;
use App\Models\Campaign;
use App\Support\ActivityPbo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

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
        $campaign = self::campaignForRow($mission, $pbo);
        if ($campaign !== null) {
            return self::campaignActivity($campaign);
        }
        if ($pbo === null) { return null; }

        // The filename is authoritative, not the optional activity ID returned
        // by Mission Control. Never associate unrelated or ambiguous PBOs.
        $candidates = Activity::query()
            ->where(function ($query) use ($pbo): void {
                $query->whereRaw('LOWER(pbo) = ?', [strtolower($pbo)])
                    ->orWhere('pbo_path', 'like', '%/'.$pbo);
            })
            ->get(['id','name','campaign_id','activity_type_id','platform_id','pbo','pbo_path','odin_enabled','addons']);
        $exact = $candidates->filter(static fn (Activity $activity): bool => self::samePbo($activity, $pbo));
        if ($exact->count() === 1) {
            $activity = $exact->first();
            // Persistent campaigns always resolve their CURRENT active event,
            // never a historical activity which happens to own the shared PBO.
            if ($activity->campaign_id && Schema::hasTable((new Campaign)->getTable())) {
                $owner = Campaign::query()->whereKey($activity->campaign_id)
                    ->where('persistent', true)->first();
                if ($owner && self::samePbo($owner, $pbo)) {
                    return self::campaignActivity($owner);
                }
            }
            return $activity;
        }
        if ($exact->count() > 1) { return self::persistentCampaignOwner($exact, $pbo); }
        return null;
    }

    /**
     * Campaign entries often have no `archivo` key: Mission Control exposes
     * the persistent campaign profile instead. Resolve only by a real web ID
     * or by a unique, exact PBO match. Never guess from a display name.
     */
    private static function campaignForRow(array $mission, ?string $pbo): ?Campaign
    {
        // Lightweight panel tests and installations without the campaign
        // migration must still allow ordinary non-campaign PBO entries.
        if (! Schema::hasTable((new Campaign)->getTable())) { return null; }

        $isCampaign = str_starts_with((string) ($mission['id'] ?? ''), 'campana:')
            || is_array($mission['campana'] ?? null)
            || is_array($mission['campana_web'] ?? null);
        $webIds = [
            $mission['campana']['web_id'] ?? null,
            $mission['campana_web']['web_id'] ?? null,
            $mission['campana_web']['id'] ?? null,
        ];
        $ids = array_values(array_unique(array_filter($webIds, static fn ($v): bool =>
            (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v > 0
        )));
        // The agent-provided campaign PBO is a constraint, never permission to
        // choose another PBO from the local database by campaign ID alone.
        $reportedPbo = $mission['campana']['pbo'] ?? $mission['campana_web']['pbo']
            ?? $mission['pbo_web'] ?? null;
        if ($isCampaign && $reportedPbo !== null
            && (! is_string($reportedPbo) || ! ActivityPbo::validFilename($reportedPbo))) {
            return null;
        }
        if ($pbo !== null && $reportedPbo !== null && strcasecmp($pbo, $reportedPbo) !== 0) {
            return null;
        }
        if ($isCampaign && count($ids) > 1) { return null; }
        if ($isCampaign && count($ids) === 1) {
            $campaign = Campaign::query()->whereKey((int) $ids[0])->where('persistent', true)->first();
            if (! $campaign) { return null; }
            $filename = $pbo ?? $reportedPbo;
            return $filename !== null && self::samePbo($campaign, $filename)
                ? $campaign : null;
        }

        $filename = $pbo ?? ($isCampaign ? $reportedPbo : null);
        if ($filename === null) { return null; }
        $matches = Campaign::query()->where('persistent', true)
            ->where(function ($query) use ($filename): void {
                $query->whereRaw('LOWER(pbo) = ?', [strtolower($filename)])
                    ->orWhere('pbo_path', 'like', '%/'.$filename);
            })->get();
        $matches = $matches->filter(static fn (Campaign $c): bool => self::samePbo($c, $filename));
        return $matches->count() === 1 ? $matches->first() : null;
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
        if (! Schema::hasTable((new Campaign)->getTable())) { return null; }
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
        // Priority 1: the activity of an ACTIVO event in this campaign. When
        // several are active, prefer the most recent event date, then its ID.
        $event = \App\Models\Event::query()
            ->whereHas('eventStatus', static fn ($q) => $q->where('name', 'ACTIVO'))
            ->whereHas('activity', static fn ($q) => $q->where('campaign_id', $campaign->id))
            ->orderByDesc('date')->orderByDesc('id')->first();
        if ($event) {
            return Activity::query()->find($event->activity_id);
        }

        // Priority 2: latest activity of the campaign. Do not privilege
        // pbo_migrated_from_activity_id: that points to a migration source,
        // not to the activity whose ODIN setting should be used today.
        return Activity::query()->where('campaign_id', $campaign->id)
            ->orderByDesc('id')->first();
    }

    /** Active event only, scoped to this campaign and the exact chosen activity. */
    public static function activeEventForActivity(Activity $activity): ?\App\Models\Event
    {
        if (! $activity->campaign_id) { return null; }
        return \App\Models\Event::query()
            ->where('activity_id', $activity->id)
            ->whereHas('eventStatus', static fn ($q) => $q->where('name', 'ACTIVO'))
            ->orderByDesc('date')->orderByDesc('id')->first();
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
