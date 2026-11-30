<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

final class AddonDependencyGraph
{
    public static function wouldCycle(int $addon, array $dependencies): bool
    {
        $edges = DB::table('addon_dependencies')->get()->groupBy('addon_id')
            ->map(fn ($rows) => $rows->pluck('dependency_id')->map(fn ($id) => (int) $id)->all())->all();
        return self::containsCycle($addon, $dependencies, $edges);
    }

    public static function containsCycle(int $addon, array $dependencies, array $edges): bool
    {
        $pending = array_map('intval', $dependencies);
        $seen = [];
        while ($pending !== []) {
            $id = array_pop($pending);
            if ($id === $addon) { return true; }
            if (isset($seen[$id])) { continue; }
            $seen[$id] = true;
            foreach ($edges[$id] ?? [] as $next) { $pending[] = (int) $next; }
        }
        return false;
    }
}
