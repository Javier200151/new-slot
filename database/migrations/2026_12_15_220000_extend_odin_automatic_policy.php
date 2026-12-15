<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('odin_launches', fn (Blueprint $t) => $t->dateTime('automatic_started_at', 6)->nullable());
    }

    public function down(): void
    {
        Schema::table('odin_launches', fn (Blueprint $t) => $t->dropColumn('automatic_started_at'));
    }
};
