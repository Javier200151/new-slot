<?php

namespace Tests\Unit;

use App\Support\BbcodeMarkup;
use PHPUnit\Framework\TestCase;

class BbcodeDefenseTest extends TestCase
{
    public function test_contact_formatting_does_not_load_embedded_media(): void
    {
        $html = BbcodeMarkup::render('[b]Consulta[/b] [img]https://example.test/a.png[/img] [pdf]https://example.test/a.pdf[/pdf]', false)->toHtml();
        self::assertStringContainsString('<strong>Consulta</strong>', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<iframe', $html);
    }

    public function test_final_allowlist_rejects_executable_tags_and_attributes(): void
    {
        $method = new \ReflectionMethod(BbcodeMarkup::class, 'sanitizeRendered');
        $html = $method->invoke(null, '<strong onclick="bad()">Texto</strong><script>bad()</script><a href="javascript:bad()">Link</a>', false);
        self::assertStringContainsString('<strong>Texto</strong>', $html);
        self::assertStringNotContainsString('onclick=', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('javascript:', $html);
    }

    public function test_user_text_cannot_substitute_internal_fragments(): void
    {
        $html = BbcodeMarkup::render('[code]literal[/code] [url=https://example.test/%%BBCODE_FRAGMENT_0%%]Link[/url]')->toHtml();
        self::assertSame(1, substr_count($html, '<pre'));
        self::assertStringContainsString('Link</a>', $html);
    }
}
