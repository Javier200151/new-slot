<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('odin_map_archive_terrains', function (Blueprint $t): void {
            $t->string('world',100)->primary();
            $t->json('definition');
            $t->json('source_files');
            $t->boolean('available')->default(true);
            $t->timestamp('seen_at');
            $t->timestamp('verified_at')->nullable();
        });
        Schema::create('odin_map_archive_layers', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('world',100)->index();
            $t->string('type',16);
            $t->char('sha256',64);
            $t->unsignedBigInteger('bytes');
            $t->boolean('active')->default(true);
            $t->timestamp('seen_at');
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('cached_at')->nullable();
            $t->timestamp('last_access_at')->nullable();
            $t->timestamp('requested_at')->nullable();
            $t->boolean('priority')->default(false);
            $t->timestamp('retry_at')->nullable();
            $t->string('error',255)->nullable();
            $t->unique(['world','type','sha256']);
            $t->index(['active','requested_at']);
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('odin_map_archive_layers');
        Schema::dropIfExists('odin_map_archive_terrains');
    }
};
