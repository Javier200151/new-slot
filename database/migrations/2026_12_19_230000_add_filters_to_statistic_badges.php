<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('statistic_badges', function (Blueprint $table): void {
            $table->string('filter_period', 12)->default('all');
            $table->unsignedBigInteger('filter_platform')->nullable();
            $table->unsignedBigInteger('filter_activity_type')->nullable();
            $table->unsignedBigInteger('filter_map')->nullable();
            $table->unsignedBigInteger('filter_campaign')->nullable();
            $table->unsignedBigInteger('filter_status')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('statistic_badges', function (Blueprint $table): void {
            $table->dropColumn(['filter_period', 'filter_platform', 'filter_activity_type', 'filter_map', 'filter_campaign', 'filter_status']);
        });
    }
};
