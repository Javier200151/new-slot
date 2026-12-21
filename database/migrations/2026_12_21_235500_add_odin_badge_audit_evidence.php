<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('odin_statistics_players') && !Schema::hasColumn('odin_statistics_players', 'evidence')) {
            Schema::table('odin_statistics_players', function (Blueprint $table): void {
                $table->json('evidence')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('odin_statistics_players') && Schema::hasColumn('odin_statistics_players', 'evidence')) {
            Schema::table('odin_statistics_players', fn (Blueprint $table) => $table->dropColumn('evidence'));
        }
    }
};
