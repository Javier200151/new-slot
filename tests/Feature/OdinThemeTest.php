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

        self::assertStringContainsString('--bg: #000000;', $html);
        self::assertStringContainsString('--sqa-action: #f59e0b;', $html);
        foreach (['.roster{--panel-accent:#77b9f2}', '.medical-card{--panel-accent:#ed929c}', '.equipment{--panel-accent:#eac17a}', '.statistics{--panel-accent:#a7e5c4}', '.vehicle-card{--panel-accent:#8ed8de}', '.selection{--panel-accent:#baadfa'] as $semanticColor) {
            self::assertStringContainsString($semanticColor, $html);
        }
        self::assertStringNotContainsString('--panel-accent', $theme);
        self::assertStringContainsString('href="/" id="sqa-home"', $html);
        self::assertStringContainsString('aria-label="Volver a Squad ALPHA"', $html);
        self::assertStringContainsString('src="/images/sqa-header-logo.png"', $html);
        self::assertFileExists(public_path('images/sqa-header-logo.png'));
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
