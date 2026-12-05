<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('odin_publications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('recording_id')->constrained('odin_recordings')->cascadeOnDelete();
            $table->foreignUuid('revision_id')->constrained('odin_revisions')->restrictOnDelete();
            $table->unsignedBigInteger('approved_by');
            $table->string('title', 255);
            $table->char('sha256', 64);
            $table->timestamps();
        });
        Schema::create('odin_links', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('publication_id')->constrained('odin_publications')->cascadeOnDelete();
            $table->char('token_hash', 64)->unique();
            $table->unsignedBigInteger('created_by');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('odin_links');
        Schema::dropIfExists('odin_publications');
    }
};
