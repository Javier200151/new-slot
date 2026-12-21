<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('odin_global_checks', function (Blueprint $t): void {
            $t->uuid('import_id')->primary();
            $t->uuid('recording_id')->nullable()->index();
            $t->uuid('revision_id')->nullable();
            $t->string('status', 32)->index();
            $t->char('parser_sha', 64)->nullable();
            $t->unsignedInteger('source_global')->nullable();
            $t->unsignedInteger('published_global')->nullable();
            $t->unsignedTinyInteger('attempts')->default(0);
            $t->string('detail', 255)->nullable();
            $t->timestamp('checked_at')->nullable();
            $t->timestamps();
        });
        Schema::create('odin_maintenance_runs', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('kind', 32);
            $t->uuid('recording_id')->nullable();
            $t->unsignedBigInteger('requested_by')->nullable();
            $t->string('status', 20)->default('pendiente');
            $t->text('result')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odin_maintenance_runs');
        Schema::dropIfExists('odin_global_checks');
    }
};
