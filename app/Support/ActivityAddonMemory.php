<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Addon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * addon_ids is the original editor's selection, including suspended items.
 * remembered_addon_ids is the persistent notice, even after reactivation.
 */
final class ActivityAddonMemory
{
    public static function normalize(array $ids): array
    {
        return array_values(array_unique(array_filter(array_map('intval', $ids),
            static fn (int $id): bool => $id > 0)));
    }

    /** Selected IDs currently unavailable, plus notices awaiting acknowledgement by forgetting. */
    public static function remembered(Activity $activity): array
    {
        $selected = self::normalize((array) ($activity->addons['addon_ids'] ?? []));
        if ($selected === []) { return []; }
        $active = Addon::query()->whereIn('id', $selected)->where('active', true)
            ->pluck('id')->map('intval')->all();
        $tracked = self::normalize((array) ($activity->addons['remembered_addon_ids'] ?? []));
        return self::normalize(array_merge(array_intersect($selected, $tracked), array_diff($selected, $active)));
    }

    /** Backfill or record a catalogue status transition, without altering activity history or timestamps. */
    public static function rememberForCatalogueIds(array $ids): void
    {
        $ids = self::normalize($ids);
        if ($ids === []) { return; }
        DB::table('activities')->select('id')->whereNotNull('addons')->orderBy('id')
            ->chunkById(100, static function ($rows) use ($ids): void {
                foreach ($rows as $row) {
                    DB::transaction(static function () use ($row, $ids): void {
                        $locked = DB::table('activities')->where('id', $row->id)->lockForUpdate()->first(['id','addons']);
                        if (! $locked) { return; }
                        $data = json_decode((string) $locked->addons, true);
                        if (! is_array($data)) { return; }
                        $selected = self::normalize((array) ($data['addon_ids'] ?? []));
                        $matches = array_intersect($selected, $ids);
                        if ($matches === []) { return; }
                        $prior = self::normalize((array) ($data['remembered_addon_ids'] ?? []));
                        $next = self::normalize(array_merge($prior, $matches));
                        if ($prior === $next) { return; }
                        $data['remembered_addon_ids'] = $next;
                        DB::table('activities')->where('id', $row->id)->update([
                            'addons' => json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                        ]);
                    });
                }
            });
    }

    /** Existing selections are retained even if the checkbox list no longer offers them. */
    public static function selectionData(Activity $activity, array $submitted): array
    {
        $data = (array) $activity->addons;
        $submitted = self::normalize($submitted);
        $active = Addon::query()->whereIn('id', $submitted)->where('active', true)
            ->pluck('id')->map('intval')->all();
        $remembered = self::remembered($activity);
        $data['addon_ids'] = self::normalize(array_merge(array_intersect($submitted, $active), $remembered));
        $data['remembered_addon_ids'] = $remembered;
        return $data;
    }

    /** Forget all notices and their corresponding selections; a later activation cannot restore them. */
    public static function forgetData(Activity $activity): array
    {
        $data = (array) $activity->addons;
        $data['addon_ids'] = array_values(array_diff(self::normalize((array) ($data['addon_ids'] ?? [])), self::remembered($activity)));
        unset($data['remembered_addon_ids']);
        return $data;
    }

    public static function notice(Activity $activity): HtmlString
    {
        $ids = self::remembered($activity);
        if ($ids === []) { return new HtmlString(''); }
        $addons = Addon::query()->whereIn('id', $ids)->get(['id','name','active'])->keyBy('id');
        $items = '';
        foreach ($ids as $id) {
            $addon = $addons->get($id);
            $name = $addon?->name ?? 'Addon #'.$id.' (eliminado del catálogo)';
            $status = $addon?->active ? 'Reactivado · seleccionado automáticamente' : 'Desactivado · excluido del lanzamiento';
            if (! $addon) { $status = 'No disponible'; }
            $items .= '<li><strong>'.e($name).'</strong> — '.e($status).'</li>';
        }
        return new HtmlString('<div class="rounded-lg border border-amber-500 p-3 text-sm">'
            .'<strong>'.count($ids).(count($ids) === 1 ? ' addon anteriormente seleccionado' : ' addons anteriormente seleccionados').'</strong>'
            .'<p>La selección se conserva. Los desactivados no se utilizan; si vuelven a activarse se recuperan automáticamente. Pulsa «Olvidar addons» para retirarlos definitivamente de esta actividad.</p>'
            .'<ul class="list-disc ps-5">'.$items.'</ul></div>');
    }
}
