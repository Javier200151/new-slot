<?php

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odin_imports', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('server_id', 64);
            $table->char('sha256', 64);
            $table->unsignedBigInteger('operation_id')->nullable()->index();
            $table->unsignedBigInteger('uploaded_by');
            $table->string('status', 20)->default('pendiente');
            $table->json('messages')->nullable();
            $table->timestamps();
            $table->unique(['server_id', 'sha256']);
        });
        Schema::create('odin_recordings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('server_id', 64);
            $table->string('odin_session_id', 190);
            $table->unsignedBigInteger('operation_id')->nullable()->index();
            $table->unsignedBigInteger('uploaded_by');
            $table->uuid('current_revision_id')->nullable();
            $table->timestamps();
            $table->unique(['server_id', 'odin_session_id']);
        });
        Schema::create('odin_revisions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('recording_id')->constrained('odin_recordings')->cascadeOnDelete();
            $table->foreignUuid('import_id')->constrained('odin_imports')->restrictOnDelete();
            $table->char('sha256', 64);
            $table->string('title', 255);
            $table->string('world_id', 190)->nullable();
            $table->unsignedInteger('world_size_m')->nullable();
            $table->timestamp('started_at')->nullable()->index();
            $table->decimal('duration_seconds', 14, 3)->default(0);
            $table->boolean('closed')->default(false);
            $table->unsignedBigInteger('player_samples');
            $table->string('status', 20)->default('review');
            $table->timestamps();
            $table->unique(['recording_id', 'sha256']);
        });
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            $guard = PermissionCatalog::guard();
            $admin = Role::query()->where('name', 'admin')->where('guard_name', $guard)->first();
            foreach (['view', 'import', 'publish'] as $action) {
                $permission = Permission::firstOrCreate(['name' => 'odin.'.$action, 'guard_name' => $guard]);
                $admin?->givePermissionTo($permission);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('odin_revisions');
        Schema::dropIfExists('odin_recordings');
        Schema::dropIfExists('odin_imports');
    }
};
