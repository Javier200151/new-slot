<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('statistic_badges')) return;

        $old = DB::table('statistic_badges')->where('slug', 'cristal')->first();
        $image = $old?->image_path;

        // The existing badge keeps its original criterion and owner/history.
        if ($old && $old->name === 'El hombre de cristal' && $old->metric === 'unconscious_avg') {
            DB::table('statistic_badges')->where('id', $old->id)->update([
                'name' => 'El rey de las siestas',
                'description' => 'Mayor promedio de inconsciencias por operativo, mínimo 3 grabaciones ODIN válidas.',
                'image_path' => null,
                'symbol' => '☾',
                'updated_at' => now(),
            ]);
        }

        // The original shield illustration now belongs to the fracture award.
        DB::table('statistic_badges')->insertOrIgnore([
            'slug' => 'fracturas',
            'name' => 'El hombre de cristal',
            'metric' => 'fractures',
            'description' => 'Mayor número histórico de fracturas nuevas registradas por ODIN, por parte del cuerpo. No requiere pérdida de consciencia.',
            'image_path' => $image,
            'symbol' => '✚',
            'direction' => 'desc',
            'min_events' => 0,
            'min_samples' => 0,
            'is_active' => true,
            'show_public' => true,
            'display_order' => ((int) DB::table('statistic_badges')->max('display_order')) + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // Non destructive: keep existing award records and customizations.
    }
};
