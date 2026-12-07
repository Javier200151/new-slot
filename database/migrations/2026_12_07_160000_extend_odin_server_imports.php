<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('odin_imports', function (Blueprint $table): void {
            $table->unsignedBigInteger('uploaded_by')->nullable()->change();
            $table->string('source_profile', 160)->nullable();
            $table->string('expected_session_id', 96)->nullable();
            $table->string('mission_name', 255)->nullable();
        });
        Schema::table('odin_recordings', fn (Blueprint $table) => $table->unsignedBigInteger('uploaded_by')->nullable()->change());
    }
    public function down(): void
    {
        // A service import has no human user. Refuse an unsafe rollback if such rows exist.
        if (\Illuminate\Support\Facades\DB::table('odin_imports')->whereNull('uploaded_by')->exists()
            || \Illuminate\Support\Facades\DB::table('odin_recordings')->whereNull('uploaded_by')->exists()) {
            throw new \RuntimeException('Existen importaciones de servicio; no se puede revertir esta migración sin conservar su identidad.');
        }
        Schema::table('odin_recordings', fn (Blueprint $table) => $table->unsignedBigInteger('uploaded_by')->nullable(false)->change());
        Schema::table('odin_imports', function (Blueprint $table): void {
            $table->dropColumn(['source_profile', 'expected_session_id', 'mission_name']);
            $table->unsignedBigInteger('uploaded_by')->nullable(false)->change();
        });
    }
};
