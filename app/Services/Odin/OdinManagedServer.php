<?php

namespace App\Services\Odin;

use App\Models\Event;
use App\Services\MissionControl\MissionControlClient;
use App\Support\ActivityPbo;
use Carbon\CarbonImmutable;
use Throwable;

/** A live, signed Mission Control snapshot, never a guess based on a mission title. */
final class OdinManagedServer
{
    public static function enabled(): bool
    {
        return OdinLaunchPolicy::strict() && (bool) config('odin.automatic_policy_enabled')
            && OdinLaunchPolicy::missionControlProfile() !== null;
    }

    public static function current(MissionControlClient $client, bool $fast = false): ?array
    {
        if (!$client->isConfigured()) { return null; }
        $health = $fast ? $client->healthForOdin() : $client->health();
        if (($health['modo'] ?? null) !== 'windows') { return null; }
        return self::identify($fast ? $client->serversForOdin() : $client->servers(), CarbonImmutable::now('UTC'));
    }

    /** Exact managed process and PBO, including physical process start time. */
    public static function identify(array $rows, CarbonImmutable $now): ?array
    {
        $matches = array_values(array_filter($rows, fn ($row) => is_array($row) && ($row['id'] ?? null) === 'operativos'));
        if (count($matches) !== 1) { return null; }
        $server = $matches[0];
        if (!in_array($server['estado'] ?? null, ['arrancando', 'en_marcha'], true)) { return null; }
        $raw = $server['desde'] ?? null;
        // ISO 8601 only; an absent or relative timestamp is not a process identity.
        if (!is_string($raw) || !preg_match('/\A\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,7})?(?:Z|[+-]\d{2}:\d{2})\z/D', $raw)) { return null; }
        try { $started = CarbonImmutable::parse($raw)->utc(); } catch (Throwable) { return null; }
        if ($started->greaterThan($now->addSeconds(5)) || $started->lessThan($now->subHours(24))) { return null; }
        $m = $server['mision'] ?? null;
        if (!is_array($m)) { return null; }
        $pbo = $m['pbo'] ?? null;
        if (!is_string($pbo) || !ActivityPbo::validFilename($pbo) || !preg_match('/\.([A-Za-z0-9_-]{1,100})\.pbo\z/iD', $pbo, $match)) { return null; }
        $world = strtolower($match[1]);
        return [
            'started' => $started, 'started_at' => $started->format('Y-m-d H:i:s.u'),
            'mission' => OdinLaunchPolicy::mission($pbo, $world), 'world' => $world, 'pbo' => $pbo,
            'event_id' => (int) ($m['evento']['id'] ?? 0), 'activity_id' => (int) ($m['actividad']['id'] ?? 0),
            'odin_loaded' => is_bool($m['odin'] ?? null) ? $m['odin'] : null,
            'campaign_id' => (int) ($m['campana']['id'] ?? 0), 'state' => $server['estado'],
            'players' => isset($server['jugadores']['actuales']) && is_numeric($server['jugadores']['actuales'])
                ? max(0, (int) $server['jugadores']['actuales']) : null,
        ];
    }

    /** A claimed manual override or auto policy belongs to this process, not the next launch of the same PBO. */
    public static function ownsClaim(object $launch, array $live): bool
    {
        if ($launch->state !== 'claimed' || $launch->ended_at !== null || $launch->mission !== $live['mission']
            || $launch->world !== $live['world'] || (int) ($launch->operation_id ?? 0) !== $live['event_id']
            || ($live['activity_id'] > 0 && (int) $launch->activity_id !== $live['activity_id'])) { return false; }
        if (!empty($launch->automatic_started_at)) { return CarbonImmutable::parse($launch->automatic_started_at, 'UTC')->equalTo($live['started']); }
        return $launch->claimed_at !== null
            && CarbonImmutable::parse($launch->claimed_at, 'UTC')->greaterThanOrEqualTo($live['started']->subSeconds(2));
    }

    /** New automatic policy only for the identified active Arma 3 operation, never an arbitrary/manual PBO. */
    public static function eligibleEvent(array $live): ?Event
    {
        if ($live['event_id'] <= 0) { return null; }
        $event = Event::query()->with(['activity.activityType', 'activity.platform', 'activity.campaign', 'eventStatus'])->find($live['event_id']);
        $activity = $event?->activity;
        if (!$activity || $event->eventStatus?->name !== 'ACTIVO' || !$activity->platform?->isArma3()
            || !in_array(mb_strtoupper(trim((string) $activity->activityType?->name)), ['OPERACIÓN','OPERACION','OPERACIONES','OPERATIVO','OPERATIVOS'], true)
            || ($live['activity_id'] > 0 && (int) $activity->id !== $live['activity_id']) || !$event->date) { return null; }
        $date = CarbonImmutable::instance($event->date)->utc();
        // Windows schedules at most 60 min before the event; allow five minutes of clock/dispatch tolerance.
        // A late start is eligible during the planned event, not for an unrelated old event ID.
        $end = $date->addMinutes(max(60, min(720, (int) ($event->duration ?: 180))) + 60);
        if ($live['started']->lessThan($date->subMinutes(65)) || $live['started']->greaterThan($end)) { return null; }
        if ($activity->campaign?->persistent) {
            // Persistent campaigns can use a different physical PBO. Require the exact campaign ID from the agent.
            if ($live['campaign_id'] !== (int) $activity->campaign_id) { return null; }
        } else {
            $path = $activity->pbo_path;
            if (!is_string($path) || !ActivityPbo::isOwnStoredPath($path) || strcasecmp(basename($path), $live['pbo']) !== 0) { return null; }
        }
        return $event;
    }
}
