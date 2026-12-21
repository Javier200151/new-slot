<?php

namespace App\Services\Odin;

use App\Models\Page;
use App\Models\Platform;
use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class OdinCatalog
{
    public static function permitted(?User $user, string $action): bool
    {
        return $user !== null && ($user->hasRole('admin') || $user->can('odin.'.$action));
    }

    /** Same audience policy as the other public pages. */
    public static function canView(?User $user): bool
    {
        if (! config('odin.enabled')) { return false; }
        return Page::query()->where('slug', 'odin')->first()?->canView($user) ?? false;
    }

    /** Only ready ODIN revisions; never expose orphaned or deleted events. */
    public function query(?User $user): Builder
    {
        return $this->baseQuery($user)->where('r.is_hidden', false);
    }

    /** Management metadata only, never used for replay or public links. */
    public function managementQuery(?User $user): Builder
    {
        abort_unless(self::canView($user), 404);
        abort_unless(self::permitted($user, 'manage-visibility'), 403);
        return $this->baseQuery($user);
    }

    private function baseQuery(?User $user): Builder
    {
        abort_unless(self::canView($user), 404);
        $platforms = Platform::query()->get(['id', 'name'])->filter(fn (Platform $platform) => $platform->isArma3())->pluck('id')->all();

        $query = DB::table('odin_recordings as r')
            ->join('odin_revisions as v', function ($join): void {
                $join->on('v.id', '=', 'r.current_revision_id')->on('v.recording_id', '=', 'r.id');
            })
            ->where('v.status', 'ready')->where('v.player_samples', '>', 0)
            ->where(function ($scope) use ($platforms): void {
                $scope->whereNull('r.operation_id')->orWhereExists($this->eventScope($platforms));
            })
            ->select(['r.id', 'r.operation_id', 'r.odin_session_id', 'r.is_hidden', 'v.id as revision_id', 'v.title', 'v.world_id', 'v.world_size_m', 'v.started_at', 'v.duration_seconds', 'v.closed']);
        // Optional column check also keeps old in-memory test fixtures usable.
        if (Schema::hasColumn('activities', 'odin_mode')) {
            $query->selectRaw('(SELECT a.odin_mode FROM events e JOIN activities a ON a.id=e.activity_id WHERE e.id=r.operation_id LIMIT 1) AS odin_mode');
        } else {
            $query->selectRaw("'tactical' AS odin_mode");
        }
        if (OdinLaunchPolicy::strict()) { $query->where('r.policy_blocked', false); }
        return $query;
    }

    private function eventScope(array $platforms): Builder
    {
        return DB::table('events as e')->selectRaw('1')
            ->join('activities as a', 'a.id', '=', 'e.activity_id')
            ->whereColumn('e.id', 'r.operation_id')
            ->whereNull('e.deleted_at')->whereNull('a.deleted_at')
            ->whereIn('a.platform_id', $platforms);
    }

    public static function metadata(object $row): array
    {
        return [
            'id' => $row->id,
            'odin_session_id' => $row->odin_session_id,
            'title' => $row->title,
            'operation_id' => $row->operation_id === null ? null : (int) $row->operation_id,
            'world' => ['id' => $row->world_id, 'size_m' => $row->world_size_m === null ? null : (int) $row->world_size_m],
            'started_at' => $row->started_at === null ? null : \Carbon\CarbonImmutable::parse($row->started_at, 'UTC')->utc()->toIso8601ZuluString(),
            'duration_seconds' => (float) $row->duration_seconds,
            'closed' => (bool) $row->closed,
            'visibility' => ($row->is_hidden ?? false) ? 'hidden' : 'page',
            'content_format' => 'odin-rpt-v1',
            'odin_mode' => 'tactical', // All browser sessions start with fog of war.
            'content_url' => route('odin.recordings.content', ['uuid' => $row->id], false),
        ];
    }

    public static function revisionPath(string $uuid): string
    {
        if (! \Illuminate\Support\Str::isUuid($uuid)) { throw new \InvalidArgumentException('Invalid ODIN revision UUID.'); }
        return 'revisions/'.$uuid.'.rpt';
    }
}
