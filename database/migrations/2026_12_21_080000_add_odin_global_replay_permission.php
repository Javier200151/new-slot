<?php

use App\Models\Permission;
use App\Models\Role;
use App\Support\PermissionCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) { return; }
        $guard = PermissionCatalog::guard();
        $permission = Permission::firstOrCreate(['name' => 'odin.view-global', 'guard_name' => $guard]);
        Role::query()->where('name', 'admin')->where('guard_name', $guard)->first()?->givePermissionTo($permission);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) { return; }
        Permission::query()->where('name', 'odin.view-global')->where('guard_name', PermissionCatalog::guard())->first()?->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
