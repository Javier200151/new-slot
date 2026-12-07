<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('activities', fn (Blueprint $t) => $t->boolean('odin_enabled')->default(false));
        Schema::create('odin_launch_scopes', function (Blueprint $t): void {
            $t->string('server_id', 80)->primary();
        });
        Schema::create('odin_launches', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('server_id', 80);
            $t->string('profile', 160);
            $t->string('collector_profile', 160);
            $t->string('mission', 190);
            $t->string('world', 100);
            $t->unsignedBigInteger('activity_id');
            $t->unsignedBigInteger('operation_id')->nullable();
            $t->unsignedBigInteger('actor_id');
            $t->boolean('enabled');
            $t->boolean('activity_default');
            $t->boolean('override')->nullable();
            $t->string('state', 20)->default('pending');
            $t->dateTime('requested_at', 6);
            $t->dateTime('expires_at', 6);
            $t->uuid('instance_id')->nullable()->unique();
            $t->dateTime('claimed_at', 6)->nullable();
            $t->index(['server_id', 'profile', 'state', 'expires_at'], 'odin_launch_pending');
        });
        Schema::create('odin_launch_instances', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->string('server_id', 80);
            $t->string('profile', 160);
            $t->string('mission', 190);
            $t->string('world', 100);
            $t->unsignedSmallInteger('http_status');
            $t->uuid('launch_id')->nullable();
            $t->boolean('enabled')->nullable();
            $t->dateTime('observed_at', 6);
            $t->dateTime('created_at', 6);
        });
        Schema::table('odin_recordings', fn (Blueprint $t) => $t->uuid('launch_id')->nullable()->index());
    }

    public function down(): void
    {
        Schema::table('odin_recordings', function (Blueprint $t): void {
            $t->dropIndex(['launch_id']);
            $t->dropColumn('launch_id');
        });
        Schema::dropIfExists('odin_launch_instances');
        Schema::dropIfExists('odin_launches');
        Schema::dropIfExists('odin_launch_scopes');
        Schema::table('activities', fn (Blueprint $t) => $t->dropColumn('odin_enabled'));
    }
};
