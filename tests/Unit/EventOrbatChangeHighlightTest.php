<?php

namespace Tests\Unit;

use Tests\TestCase;

class EventOrbatChangeHighlightTest extends TestCase
{
    public function test_all_occupancy_changes_are_highlighted_on_both_faces(): void
    {
        $js = file_get_contents(public_path('js/events.js'));
        $view = file_get_contents(resource_path('views/events/show.blade.php'));
        $css = file_get_contents(public_path('css/events.css'));
        $realtime = file_get_contents(public_path('js/event-orbat-realtime.js'));
        $this->assertStringContainsString('data-orbat-occupancy=', $view);
        $this->assertStringContainsString('previousOccupancy.get(key) !== occupant', $js);
        $this->assertStringContainsString('if (highlightRemote === true) orbatHighlights.set(key, now + orbatHighlightDuration)', $js);
        $this->assertStringContainsString('refreshOrbat(event.detail?.highlight === true)', $js);
        $this->assertStringContainsString('data.socket === api.socketId', $realtime);
        $this->assertStringContainsString('invalidate(true)', $realtime);
        $this->assertStringContainsString('--orbat-change-glow: #ef6262', $css);
        $this->assertStringContainsString('[data-marking-row][data-slot-key]', $js);
        $this->assertStringContainsString('orbatHighlightDuration = 3200', $js);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);
        $this->assertStringContainsString('animation: orbat-slot-updated 3200ms', $css);
    }
}
