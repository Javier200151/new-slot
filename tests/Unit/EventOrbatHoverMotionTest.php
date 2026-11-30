<?php

namespace Tests\Unit;

use Tests\TestCase;

class EventOrbatHoverMotionTest extends TestCase
{
    public function test_hover_keeps_long_orbat_cards_flat_and_preserves_explicit_flip(): void
    {
        $css = file_get_contents(public_path('css/event-orbat-markings.css'));
        $this->assertMatchesRegularExpression('/:hover:not\(\.is-flipping\):not\(\.is-marking-face\)\{transform:translateY\(-1px\);/', $css);
        $this->assertStringContainsString('transition:transform .45s cubic-bezier(.22,.61,.36,1)', $css);
        $this->assertStringContainsString('(pointer:fine) and (prefers-reduced-motion:no-preference)', $css);
        $this->assertStringContainsString('@keyframes sqa-orbat-flip', $css);
        $this->assertStringContainsString('rotateY(90deg)', $css);
        $this->assertStringContainsString('prefers-reduced-motion:reduce', $css);
    }
}
