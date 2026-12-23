<?php

namespace App\Services\MissionControl;

use App\Models\Activity;
use App\Support\ActivityPbo;

/**
 * Resolves the website ODIN preference for a PBO listed by Mission Control as
 * an unlinked folder file. Never alters the agent's mission list or readiness.
 */
final class MissionControlOdinSource
{
    public static function resolve(array $mission): ?Activity
    {
        $id = $mission['id'] ?? null;
        if (! is_string($id) || ! str_starts_with($id, 'archivo:')
            || is_array($mission['actividad'] ?? null)) {
            return null;
        }

        $pbo = $mission['archivo']['pbo'] ?? null;
        if (! is_string($pbo) || ! ActivityPbo::validFilename($pbo)
            || $id !== 'archivo:'.$pbo) {
            return null;
        }

        // The metadata must still be attached to a non-deleted activity. Do not
        // use fuzzy matching or 'latest' because it could enable another mission.
        $candidates = Activity::query()->whereNotNull('pbo_path')
            ->whereRaw('LOWER(pbo) = ?', [strtolower($pbo)])
            ->get(['id', 'name', 'pbo', 'pbo_path', 'odin_enabled']);

        return self::uniqueOwner($candidates, $pbo);
    }

    /** @param iterable<Activity> $candidates */
    public static function uniqueOwner(iterable $candidates, string $pbo): ?Activity
    {
        $owner = null;
        foreach ($candidates as $candidate) {
            if (! $candidate->pbo_path || ! is_string($candidate->pbo)
                || $candidate->pbo !== $pbo) {
                continue;
            }
            if ($owner !== null) { return null; }
            $owner = $candidate;
        }
        return $owner;
    }
}
