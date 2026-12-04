<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('member_procedure_settings', function (Blueprint $table): void {
            $table->json('telegram_server_platform_ids')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('member_procedure_settings', function (Blueprint $table): void {
            $table->dropColumn('telegram_server_platform_ids');
        });
    }
};
