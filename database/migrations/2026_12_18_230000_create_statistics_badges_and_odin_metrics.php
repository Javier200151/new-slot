<?php

use App\Services\Statistics\MetricCatalog;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('statistic_badges', function (Blueprint $t): void {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name', 120);
            $t->text('description');
            $t->string('image_path')->nullable();
            $t->string('symbol', 20)->default('★');
            $t->string('metric', 64);
            $t->string('direction', 4)->default('desc');
            $t->unsignedInteger('min_events')->default(0);
            $t->unsignedInteger('min_samples')->default(0);
            $t->boolean('is_active')->default(true);
            $t->boolean('show_public')->default(true);
            $t->unsignedInteger('display_order')->default(0);
            $t->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $t->decimal('holder_value', 18, 4)->nullable();
            $t->timestamps();
        });
        Schema::create('odin_statistics_sessions', function (Blueprint $t): void {
            $t->uuid('recording_id')->primary();
            $t->uuid('revision_id')->index();
            $t->unsignedInteger('algorithm');
            $t->unsignedBigInteger('event_id')->nullable()->index();
            $t->dateTime('started_at')->nullable()->index();
            $t->decimal('duration_seconds',14,3);
            $t->boolean('closed');
            $t->json('coverage');
            $t->timestamps();
        });
        Schema::create('odin_statistics_players', function (Blueprint $t): void {
            $t->id();
            $t->uuid('recording_id')->index();
            $t->unsignedBigInteger('player_id');
            $t->unsignedBigInteger('user_id')->nullable()->index();
            $t->json('metrics');
            $t->unique(['recording_id','player_id']);
            $t->foreign('recording_id')->references('recording_id')->on('odin_statistics_sessions')->cascadeOnDelete();
        });
        foreach (MetricCatalog::defaults() as $i => [$slug,$name,$metric,$description,$minEvents,$minSamples,$symbol]) {
            DB::table('statistic_badges')->insertOrIgnore([
                'slug'=>$slug,'name'=>$name,'metric'=>$metric,'description'=>$description,'min_events'=>$minEvents,
                'min_samples'=>$minSamples,'symbol'=>$symbol,'display_order'=>$i,
                'is_active'=>MetricCatalog::PLAYER[$metric][2] !== 'pending',
                'created_at'=>now(),'updated_at'=>now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('odin_statistics_players');
        Schema::dropIfExists('odin_statistics_sessions');
        Schema::dropIfExists('statistic_badges');
    }
};
