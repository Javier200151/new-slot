<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

final class PublicCatalogBladeSyntaxTest extends TestCase
{
    public function test_activity_event_and_numbering_templates_compile_to_valid_php(): void
    {
        foreach (['activities/index', 'events/index', 'events/partials/orbat', 'odin/tag'] as $view) {
            $compiled = Blade::compileString(file_get_contents(resource_path('views/'.$view.'.blade.php')));
            self::assertNotEmpty(token_get_all($compiled, TOKEN_PARSE), $view);
        }
    }
}
