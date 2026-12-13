<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('odin_archive_objects', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('kind', 12);
            $t->uuid('source_id');
            $t->uuid('recording_id')->nullable()->index();
            $t->char('sha256',64);
            $t->unsignedBigInteger('bytes');
            $t->timestamp('verified_at')->nullable();
            $t->timestamp('evicted_at')->nullable();
            $t->timestamp('requested_at')->nullable();
            $t->timestamp('last_access_at')->nullable();
            $t->string('error',255)->nullable();
            $t->timestamp('retry_at')->nullable();
            $t->timestamps();
            $t->unique(['kind','source_id']);
        });
        Schema::create('odin_archive_settings', function (Blueprint $t): void {
            $t->string('server_id',64)->primary();
            $t->unsignedInteger('keep_recent')->default(10);
            $t->unsignedInteger('cache_hours')->default(24);
            $t->unsignedInteger('cache_mib')->default(3072);
            $t->unsignedInteger('sync_minutes')->default(5);
            $t->timestamp('last_poll_at')->nullable();
            $t->timestamp('sync_requested_at')->nullable();
            $t->timestamp('last_sync_at')->nullable();
            $t->uuid('last_scan_id')->nullable();
        });
        Schema::create('odin_archive_inventory', function (Blueprint $t): void {
            $t->string('session_id',96)->primary();
            $t->uuid('launch_id')->nullable();
            $t->char('sha256',64);
            $t->string('title',255);
            $t->unsignedBigInteger('bytes');
            $t->uuid('import_id')->nullable();
            $t->string('status',24);
            $t->string('error',255)->nullable();
            $t->timestamp('seen_at');
            $t->uuid('scan_id')->nullable()->index();
            $t->timestamp('retry_at')->nullable();
        });
    }
    public function down(): void
    {
        Schema::dropIfExists('odin_archive_inventory');
        Schema::dropIfExists('odin_archive_settings');
        Schema::dropIfExists('odin_archive_objects');
    }
};
