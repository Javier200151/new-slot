<?php

namespace Tests\Feature;

use App\Services\Diagnostics\BladeSyntaxChecker;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Tests\TestCase;

final class AllBladeSyntaxTest extends TestCase
{
    public function test_every_application_blade_view_compiles_to_valid_php(): void
    {
        // The production command uses this same checker. Include all application
        // views and partials, including Mi perfil and Filament.
        $result = app(BladeSyntaxChecker::class)->check(resource_path('views'));

        self::assertGreaterThan(0, $result['checked']);
        self::assertSame([], $result['errors'], implode("\n", array_map(
            fn (string $path, string $message): string => $path.': '.$message,
            array_keys($result['errors']),
            array_values($result['errors']),
        )));
    }

    public function test_checker_reports_broken_compiled_php_by_template_path(): void
    {
        $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'sqa-blade-'.Str::uuid();
        File::makeDirectory($directory);

        try {
            File::put($directory.'/valid.blade.php', <<<'BLADE'
@php
    $value = 1;
@endphp
@if($value)
    <p class="valid">{{ $value }}</p>
@endif
BLADE);
            File::put($directory.'/broken.blade.php', <<<'BLADE'
@php
    $value = ;
@endphp
BLADE);
            File::put($directory.'/not-a-view.txt', 'Outside the Blade check');

            $result = app(BladeSyntaxChecker::class)->check($directory);

            self::assertSame(2, $result['checked']);
            self::assertSame(['broken.blade.php'], array_keys($result['errors']));
            self::assertStringContainsString('PHP:', $result['errors']['broken.blade.php']);
        } finally {
            File::deleteDirectory($directory);
        }
    }
}
