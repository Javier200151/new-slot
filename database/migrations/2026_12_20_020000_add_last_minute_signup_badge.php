<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('statistic_badges')) return;
        DB::table('statistic_badges')->insertOrIgnore([
            'slug' => 'queda-algun-hueco',
            'name' => '¿Queda algún hueco?',
            'description' => 'Más operativos en los que se apuntó por sí mismo entre 30 minutos antes y 30 minutos después de la hora de inicio. Un máximo de una inscripción por jugador y operativo.',
            'symbol' => '◷',
            'metric' => 'last_minute_signups',
            'direction' => 'desc',
            'min_events' => 0,
            'min_samples' => 0,
            'is_active' => true,
            'show_public' => true,
            'display_order' => 25,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        if (Schema::hasTable('statistic_badges')) {
            DB::table('statistic_badges')->where('slug', 'queda-algun-hueco')->delete();
        }
    }
};
