<?php

namespace Tests\Feature;

use App\Services\Odin\OdinViewer;
use Tests\TestCase;

class OdinThemeTest extends TestCase
{
    public function test_viewer_uses_squad_alpha_palette_and_preserves_original_markup(): void
    {
        $original = file_get_contents(resource_path('odin/viewer.html'));
        $theme = file_get_contents(resource_path('odin/squad-alpha-theme.css'));
        $context = ['public' => false, 'canImport' => true, 'canPublish' => false, 'csrf' => 'test-token'];

        $response = OdinViewer::render($context);
        $html = $response->getContent();

        self::assertStringContainsString('--bg: #05070a;', $html);
        self::assertStringContainsString('--mint: #f59e0b;', $html);
        self::assertSame(1, substr_count($html, $theme));
        self::assertStringContainsString('id="odin-web-context"', $html);
        self::assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $withoutTheme = str_replace("\n".$theme."\n", '', $html);
        $expected = str_replace('<!-- ODIN_WEB_CONTEXT -->', '<script id="odin-web-context" type="application/json">'.json_encode($context, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR).'</script>', $original);
        // Native RPT pickers intentionally have no extension filter.
        $expected = str_replace(' accept=".rpt,.txt"', '', $expected);
        self::assertSame($expected, $withoutTheme);
    }
}
