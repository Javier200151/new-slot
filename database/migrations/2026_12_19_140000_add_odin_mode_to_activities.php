<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->string('odin_mode', 16)->default('global');
        });
        // Preserve the no-spoilers behaviour of all already published ODIN operations.
        DB::table('activities')->where('odin_enabled', true)->update(['odin_mode' => 'tactical']);
    }

    public function down(): void
    {
        Schema::table('activities', function (Blueprint $table): void {
            $table->dropColumn('odin_mode');
        });
    }
};
