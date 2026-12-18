<?php

use App\Services\Statistics\MetricCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        foreach (MetricCatalog::defaults() as [$slug,$name,$metric,$description,$minEvents,$minSamples,$symbol]) {
            if ($slug !== 'cazador-helicopteros') {
                continue;
            }

            // Existing custom badges and user edits are never overwritten.
            DB::table('statistic_badges')->insertOrIgnore([
                'slug'=>$slug,'name'=>$name,'metric'=>$metric,'description'=>$description,
                'min_events'=>$minEvents,'min_samples'=>$minSamples,'symbol'=>$symbol,
                'is_active'=>true,'show_public'=>true,
                'display_order'=>(int) DB::table('statistic_badges')->max('display_order')+1,
                'created_at'=>now(),'updated_at'=>now(),
            ]);
            break;
        }
    }

    public function down(): void
    {
        // Preserve user customizations and historical facts on rollback.
        // On an older code version the new metric cannot score and can be disabled in Filament.
    }
};
