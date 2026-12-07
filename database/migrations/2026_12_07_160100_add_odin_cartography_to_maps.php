<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('maps', function (Blueprint $table): void {
            $table->string('odin_world_id', 100)->nullable()->unique();
            $table->string('odin_metadata_path')->nullable();
            $table->string('odin_orography_path')->nullable();
            $table->string('odin_satellite_path')->nullable();
            $table->string('odin_relief_path')->nullable();
        });
    }
    public function down(): void
    {
        Schema::table('maps', function (Blueprint $table): void {
            $table->dropUnique(['odin_world_id']);
            $table->dropColumn(['odin_world_id', 'odin_metadata_path', 'odin_orography_path', 'odin_satellite_path', 'odin_relief_path']);
        });
    }
};
