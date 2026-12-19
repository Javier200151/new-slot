<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // If the original migration has not yet been applied, these columns already exist.
        if (! Schema::hasTable('instagram_tokens') || Schema::hasColumn('instagram_tokens', 'initialized_at')) {
            return;
        }
        Schema::table('instagram_tokens', function (Blueprint $table): void {
            $table->timestamp('initialized_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->string('last_error_code', 32)->nullable();
            $table->text('last_error_message')->nullable();
            $table->string('env_fingerprint', 64)->nullable();
        });
    }
    public function down(): void
    {
        if (! Schema::hasTable('instagram_tokens') || ! Schema::hasColumn('instagram_tokens', 'initialized_at')) {
            return;
        }
        Schema::table('instagram_tokens', function (Blueprint $table): void {
            $table->dropColumn(['initialized_at','last_attempt_at','last_error_at','last_error_code','last_error_message','env_fingerprint']);
        });
    }
};
