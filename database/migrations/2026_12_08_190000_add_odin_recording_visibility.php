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
        Schema::table('odin_recordings', function (Blueprint $table): void {
            $table->boolean('is_hidden')->default(false);
        });
        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            $guard = PermissionCatalog::guard();
            $permission = Permission::firstOrCreate(['name' => 'odin.manage-visibility', 'guard_name' => $guard]);
            Role::query()->where('name', 'admin')->where('guard_name', $guard)->first()?->givePermissionTo($permission);
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::table('odin_recordings', fn (Blueprint $table) => $table->dropColumn('is_hidden'));
        if (Schema::hasTable('permissions')) {
            Permission::query()->where('name', 'odin.manage-visibility')->where('guard_name', PermissionCatalog::guard())->first()?->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }
};
