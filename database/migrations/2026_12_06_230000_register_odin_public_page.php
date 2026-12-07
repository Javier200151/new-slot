<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::table('pages')->where('slug', 'odin')->exists()) { return; }
        DB::table('pages')->insert([
            'title' => 'Odín', 'slug' => 'odin', 'template' => 'content',
            'content' => 'Visor de grabaciones de Arma 3.', 'is_published' => true,
            'visible_to' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function down(): void
    {
        // No borrar la configuración de audiencia editada en Filament.
    }
};
