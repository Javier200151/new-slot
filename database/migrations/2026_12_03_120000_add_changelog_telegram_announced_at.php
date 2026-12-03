<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('changelog_entries', function (Blueprint $table): void {
            $table->timestamp('telegram_announced_at')->nullable()->index();
        });

        // Existing published releases must never be announced retroactively.
        DB::table('changelog_entries')->where('is_published', true)
            ->where(function ($query): void {
                $query->whereNull('published_at')->orWhere('published_at', '<=', now());
            })->update(['telegram_announced_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('changelog_entries', function (Blueprint $table): void {
            $table->dropColumn('telegram_announced_at');
        });
    }
};
