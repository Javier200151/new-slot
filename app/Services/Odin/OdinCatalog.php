<?php

namespace App\Services\Odin;

use App\Models\Platform;
use App\Models\User;
use App\Support\ActivityTypeAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class OdinCatalog
{
    public static function permitted(User $user, string $action): bool
    {
        return $user->hasRole('admin') || $user->can('odin.'.$action);
    }

    /** ODIN requires its own permission plus the existing event-type permission.
     * Unlinked recordings are restricted to administrators until associated.
     * Never treat an orphaned/deleted event as an unlinked recording.
     */
    public function query(User $user): Builder
    {
        abort_unless(self::permitted($user, 'view'), 403);
        $admin = $user->hasRole('admin');
        $types = $admin ? [] : ActivityTypeAccess::allowedTypeIds($user, 'events', 'view');
        $platforms = Platform::query()->get(['id', 'name'])->filter(fn (Platform $platform) => $platform->isArma3())->pluck('id')->all();

        return DB::table('odin_recordings as r')
            ->join('odin_revisions as v', function ($join): void {
                $join->on('v.id', '=', 'r.current_revision_id')->on('v.recording_id', '=', 'r.id');
            })
            ->where('v.status', 'ready')->where('v.player_samples', '>', 0)
            ->where(function ($scope) use ($admin, $types, $platforms): void {
                if ($admin) { $scope->whereNull('r.operation_id')->orWhereExists($this->eventScope($types, $platforms, true)); }
                else { $scope->whereExists($this->eventScope($types, $platforms, false)); }
            })
            ->select(['r.id', 'r.operation_id', 'r.odin_session_id', 'v.id as revision_id', 'v.title', 'v.world_id', 'v.world_size_m', 'v.started_at', 'v.duration_seconds', 'v.closed']);
    }

    private function eventScope(array $types, array $platforms, bool $admin): Builder
    {
        return DB::table('events as e')->selectRaw('1')
            ->join('activities as a', 'a.id', '=', 'e.activity_id')
            ->whereColumn('e.id', 'r.operation_id')
            ->whereNull('e.deleted_at')->whereNull('a.deleted_at')
            ->whereIn('a.platform_id', $platforms)
            ->when(! $admin, fn ($q) => $q->whereIn('a.activity_type_id', $types));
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
            'visibility' => 'private',
            'content_format' => 'odin-rpt-v1',
            'content_url' => route('odin.recordings.content', ['uuid' => $row->id], false),
        ];
    }

    public static function revisionPath(string $uuid): string
    {
        if (! \Illuminate\Support\Str::isUuid($uuid)) { throw new \InvalidArgumentException('Invalid ODIN revision UUID.'); }
        return 'revisions/'.$uuid.'.rpt';
    }
}
