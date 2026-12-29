<?php

use App\Support\ActivityAddonMemory;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        ActivityAddonMemory::rememberForCatalogueIds(
            DB::table('addons')->where('active', false)->pluck('id')->all()
        );
    }

    public function down(): void
    {
        // Intentionally preserve the editor's notices and selections on rollback.
    }
};
