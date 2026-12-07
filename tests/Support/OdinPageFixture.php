<?php

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

trait OdinPageFixture
{
    private function installOdinPage(): void
    {
        DB::statement('CREATE TABLE pages (id INTEGER PRIMARY KEY, title TEXT, slug TEXT UNIQUE, template TEXT, content TEXT, is_published INTEGER, visible_to TEXT, created_at TEXT, updated_at TEXT, deleted_at TEXT)');
        $migration = require database_path('migrations/2026_12_06_230000_register_odin_public_page.php');
        $migration->up();
        config(['odin.enabled' => true]);
    }
}
