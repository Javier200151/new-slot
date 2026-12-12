<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('event_orbat_group_settings', function (Blueprint $table): void {
            $table->json('color_order')->nullable();
        });
        Schema::table('event_orbat_group_command_history', function (Blueprint $table): void {
            $table->json('previous_color_order')->nullable();
            $table->json('new_color_order')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('event_orbat_group_command_history', fn (Blueprint $table) => $table->dropColumn(['previous_color_order', 'new_color_order']));
        Schema::table('event_orbat_group_settings', fn (Blueprint $table) => $table->dropColumn('color_order'));
    }
};
