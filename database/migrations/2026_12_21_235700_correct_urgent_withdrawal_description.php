<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('statistic_badges')) return;

        // Only update the exact old official wording; never overwrite a custom admin description.
        DB::table('statistic_badges')
            ->where('slug', 'ultimo')
            ->whereIn('description', [
                'Mayor número de desapuntes en las dos horas anteriores o después del operativo, incluso realizados por administradores.',
                'Mayor número de bajas del ORBAT a última hora o después del operativo.',
                'Mayor número de desapuntes voluntarios el día del operativo.',
            ])
            ->update(['description' => 'Mayor número de operativos en los que fue desapuntado entre 2 horas antes y 24 horas después del inicio, incluso por administradores. Si vuelve a apuntarse, no cuenta.']);
    }

    public function down(): void
    {
        // Do not overwrite any description subsequently customized by an administrator.
    }
};
