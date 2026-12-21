<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('statistic_badges')) return;
        DB::table('statistic_badges')->where('slug', 'queda-algun-hueco')
            ->where('metric', 'last_minute_signups')
            ->update(['description' => 'Más operativos con inscripción propia o administrativa desde 30 minutos antes hasta 24 horas después del inicio, manteniendo la inscripción. Máximo un punto por jugador y operativo.']);
    }

    public function down(): void
    {
        // Do not overwrite subsequent administrator edits.
    }
};
