<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasTable('statistic_badges')) return;

        // Only update known legacy text, never an administrator's customized description.
        foreach ([
            'inmortal' => [
                'old' => [
                    'Mayor número de operativos seguidos registrados sin inconsciencias.',
                    'Mayor porcentaje de operativos registrados sin inconsciencias.',
                ],
                'new' => 'Mayor racha de operativos participados sin caer inconsciente; los operativos no jugados no interrumpen la racha.',
            ],
            'cazador-helicopteros' => [
                'old' => [
                    'Mayor número de helicópteros hostiles derribados con cohetes.',
                    'Mayor número de helicópteros hostiles derribados con misiles.',
                    'Mayor número de helicópteros hostiles derribados con cohetes o misiles.',
                ],
                'new' => 'Mayor número estimado de aeronaves hostiles (helicópteros, aviones y cazas) destruidas en vuelo con misiles o cohetes.',
            ],
        ] as $slug => $labels) {
            DB::table('statistic_badges')
                ->where('slug', $slug)
                ->whereIn('description', $labels['old'])
                ->update(['description' => $labels['new']]);
        }
    }

    public function down(): void
    {
        // Never undo user-edited descriptions or historical awards.
    }
};
