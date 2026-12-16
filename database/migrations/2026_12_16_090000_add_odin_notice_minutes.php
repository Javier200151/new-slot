<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
return new class extends Migration {
    public function up(): void { Schema::table('member_procedure_settings', fn (Blueprint $table) => $table->unsignedSmallInteger('telegram_odin_notice_minutes')->default(10)); }
    public function down(): void { Schema::table('member_procedure_settings', fn (Blueprint $table) => $table->dropColumn('telegram_odin_notice_minutes')); }
};
