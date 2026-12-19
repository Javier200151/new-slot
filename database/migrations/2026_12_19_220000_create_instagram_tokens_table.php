<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('instagram_tokens', function (Blueprint $table): void {
            $table->unsignedTinyInteger('id')->primary();
            $table->text('token_ciphertext');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('refreshed_at')->nullable();
            $table->timestamp('initialized_at')->nullable();
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('last_error_at')->nullable();
            $table->string('last_error_code', 32)->nullable();
            $table->text('last_error_message')->nullable();
            $table->string('env_fingerprint', 64)->nullable();
            $table->timestamp('updated_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('instagram_tokens');
    }
};
