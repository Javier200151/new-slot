<?php

namespace App\Services\Odin;

use App\Models\Activity;
use App\Models\Event;
use App\Models\Platform;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Read-only projection of the existing recording/launch associations. */
final class OdinRecordingLinks
{
    private ?bool $allowed = null;
    private array $activities = [];
    private array $events = [];
    private array $eventResults = [];

    public function allowed(): bool
    {
        try {
            return $this->allowed ??= (bool) (config('odin.enabled')
                && Schema::hasTable('pages') && Schema::hasTable('odin_recordings')
                && Schema::hasTable('odin_revisions') && Schema::hasTable('odin_launches')
                && OdinCatalog::canView(auth()->user()));
        } catch (QueryException $exception) {
            report($exception);
            return $this->allowed = false;
        }
    }

    public function prime(iterable $activityIds): void
    {
        if (! $this->allowed()) { return; }
        $ids = collect($activityIds)->filter()->map(fn ($id) => (int) $id)->unique()
            ->reject(fn ($id) => array_key_exists($id, $this->activities))->values()->all();
        if (! $ids) { return; }
        foreach ($ids as $id) { $this->activities[$id] = collect(); }
        try {
            $platforms = Platform::query()->get(['id', 'name'])->filter(fn (Platform $p) => $p->isArma3())->pluck('id');
            $rows = (new OdinCatalog)->query(auth()->user())
                ->leftJoin('events as oe', 'oe.id', '=', 'r.operation_id')
                ->leftJoin('odin_launches as ol', function ($join): void {
                    $join->on('ol.id', '=', 'r.launch_id')->where('ol.state', 'claimed')->where('ol.enabled', true);
                })
                ->join('activities as oa', function ($join): void {
                    // An explicit event association takes precedence over a launch without one.
                    $join->on('oa.id', '=', DB::raw('COALESCE(oe.activity_id, ol.activity_id)'));
                })
                ->whereNull('oa.deleted_at')->whereIn('oa.platform_id', $platforms)
                ->whereIn('oa.id', $ids)
                ->addSelect('oa.id as activity_id', 'oe.date as event_date')
                ->orderByDesc('v.started_at')->orderBy('r.id')->get();
            foreach ($rows->groupBy('activity_id') as $id => $group) {
                $this->activities[(int) $id] = $group->values();
            }
        } catch (QueryException $exception) {
            report($exception);
            $this->allowed = false;
            $this->activities = [];
            $this->eventResults = [];
        }
    }

    public function forActivity(int $id): Collection
    {
        $this->prime([$id]);
        return $this->activities[$id] ?? collect();
    }

    /** Exact event link first; never guess across activities or ambiguous dates. */
    public function forEvent(Event $event): Collection
    {
        if (! $this->allowed() || ! $event->exists || ! $event->activity_id) { return collect(); }
        $id = (int) $event->getKey();
        if (isset($this->eventResults[$id])) { return $this->eventResults[$id]; }
        $rows = $this->forActivity((int) $event->activity_id);
        $result = $rows->filter(function ($row) use ($event, $id): bool {
            if ($row->operation_id !== null) {
                // A recording explicitly assigned to another event is never borrowed.
                return (int) $row->operation_id === $id && self::overlaps($row, $event) !== false;
            }
            // A trusted launch can establish the activity without specifying a date.
            // Only project it onto an event when exactly one eligible interval overlaps.
            if (self::overlaps($row, $event) !== true) { return false; }
            $activityId = (int) $event->activity_id;
            $candidates = $this->events[$activityId] ??= Event::query()->where('activity_id', $activityId)
                ->whereHas('eventStatus', fn ($query) => $query->whereIn('name', ['ACTIVO', 'FINALIZADO']))
                ->get(['id', 'activity_id', 'date', 'end_date', 'duration']);
            $matches = $candidates->filter(fn (Event $candidate) => self::overlaps($row, $candidate) === true);
            return $matches->count() === 1 && (int) $matches->first()->id === $id;
        })->values();
        // Explicit event associations precede inferred associations; newest first within each group.
        return $this->eventResults[$id] = $result->sortBy(fn ($row) => $row->operation_id === null ? 1 : 0)->values();
    }

    /** Null denotes missing timing information, not a proven mismatch. */
    public static function overlaps(object $row, Event $event): ?bool
    {
        if (! $row->started_at || ! $event->date) { return null; }
        $start = CarbonImmutable::instance($event->date)->utc();
        $end = $event->end_date ? CarbonImmutable::instance($event->end_date)->utc()
            : ($event->duration > 0 ? $start->addMinutes($event->duration) : null);
        if (! $end || $end->lessThanOrEqualTo($start)) { return null; }
        $recordStart = CarbonImmutable::parse($row->started_at, 'UTC')->utc();
        $duration = max(0, (float) $row->duration_seconds);
        $recordEnd = $recordStart->addMicroseconds((int) round($duration * 1000000));
        return $recordStart->lessThan($end) && ($duration === 0.0
            ? $recordStart->greaterThanOrEqualTo($start) : $recordEnd->greaterThan($start));
    }

    public function showsTag(?Activity $activity): bool
    {
        if (! $activity || ! $this->allowed()) { return false; }
        if ($this->forActivity((int) $activity->id)->isNotEmpty()) { return true; }
        if (! $this->allowed()) { return false; }
        $type = $activity->activityType;
        $platform = $activity->platform;
        return (bool) ($type?->usesPbo() && $platform?->has_pbo && $platform->isArma3()
            && in_array(Str::upper(Str::ascii(trim((string) $type->name))), ['OPERATIVO', 'OPERATIVOS', 'OPERACION', 'OPERACIONES'], true));
    }

    public static function url(object $row): string
    {
        // The original viewer already supports selecting a recording by UUID.
        return route('odin.index', ['grabacion' => $row->id]);
    }

    public function listing(Activity|Event|null $record): HtmlString
    {
        $rows = $record instanceof Event ? $this->forEvent($record)
            : ($record instanceof Activity ? $this->forActivity((int) $record->id) : collect());
        return new HtmlString(view('odin.recording-list', ['recordings' => $rows])->render());
    }
}
