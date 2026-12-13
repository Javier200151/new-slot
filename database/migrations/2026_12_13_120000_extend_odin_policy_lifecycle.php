<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('odin_launches', fn (Blueprint $t) => $t->dateTime('ended_at', 6)->nullable());
        Schema::table('odin_recordings', fn (Blueprint $t) => $t->boolean('policy_blocked')->default(false));
        // Pre-upgrade claims cannot be assumed to represent the currently running process.
        DB::table('odin_launches')->where('state', 'claimed')->update(['ended_at' => now()->utc()->format('Y-m-d H:i:s.u')]);
    }
    public function down(): void
    {
        Schema::table('odin_recordings', fn (Blueprint $t) => $t->dropColumn('policy_blocked'));
        Schema::table('odin_launches', fn (Blueprint $t) => $t->dropColumn('ended_at'));
    }
};
