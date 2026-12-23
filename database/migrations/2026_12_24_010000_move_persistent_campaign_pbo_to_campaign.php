<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('campaign', function (Blueprint $table): void {
            $table->string('pbo')->nullable();
            $table->string('pbo_path')->nullable();
            $table->unsignedBigInteger('pbo_size_bytes')->nullable();
            $table->unsignedBigInteger('pbo_uploaded_by')->nullable();
            $table->dateTime('pbo_uploaded_at')->nullable();
            $table->unsignedBigInteger('pbo_migrated_from_activity_id')->nullable();
        });

        // The newest activity is determined by creation order (id), NOT upload date.
        // Never unlink historical private files during the backfill.
        DB::table('campaign')->where('persistent', true)->orderBy('id')->get()->each(function ($campaign): void {
            $latest = DB::table('activities')->where('campaign_id', $campaign->id)
                ->whereNull('deleted_at')->whereNotNull('pbo_path')
                ->orderByDesc('id')->first();
            if (! $latest) { return; }
            $cols = ['pbo', 'pbo_path', 'pbo_size_bytes', 'pbo_uploaded_by', 'pbo_uploaded_at'];
            $shared = [];
            foreach ($cols as $col) { $shared[$col] = $latest->{$col}; }
            DB::table('campaign')->where('id', $campaign->id)->update(
                $shared + ['pbo_migrated_from_activity_id' => $latest->id]
            );
            $shared['pbo_key'] = 'campaign:' . $campaign->id;
            DB::table('activities')->where('campaign_id', $campaign->id)->update($shared);
        });
    }

    public function down(): void
    {
        // Never delete files or try to reconstruct historic differing PBOs on rollback.
        Schema::table('campaign', function (Blueprint $table): void {
            $table->dropColumn(['pbo', 'pbo_path', 'pbo_size_bytes', 'pbo_uploaded_by',
                'pbo_uploaded_at', 'pbo_migrated_from_activity_id']);
        });
    }
};
