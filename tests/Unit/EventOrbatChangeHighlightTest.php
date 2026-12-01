<?php

namespace Tests\Unit;

use Tests\TestCase;

class EventOrbatChangeHighlightTest extends TestCase
{
    public function test_all_occupancy_changes_are_highlighted_on_both_faces(): void
    {
        $js = file_get_contents(public_path('js/events.js'));
        $view = file_get_contents(resource_path('views/events/partials/orbat.blade.php'));
        $css = file_get_contents(public_path('css/events.css'));
        $realtime = file_get_contents(public_path('js/event-orbat-realtime.js'));
        $this->assertStringContainsString('data-orbat-occupancy=', $view);
        $this->assertStringContainsString('previous.identity !== occupant.identity', $js);
        $this->assertStringContainsString('if (highlightRemote === true)', $js);
        $this->assertStringContainsString('refreshOrbat(event.detail?.highlight === true)', $js);
        $this->assertStringContainsString('data.socket === api.socketId', $realtime);
        $this->assertStringContainsString('invalidate(true)', $realtime);
        $this->assertStringContainsString('previous.occupied && !occupant.occupied && !currentIdentities.has(previous.identity)', $js);
        $this->assertStringContainsString('data-orbat-occupied=', $view);
        $this->assertStringContainsString('--orbat-change-rgb: 232, 182, 92', $css);
        $this->assertStringContainsString('--orbat-change-rgb: 239, 98, 98', $css);
        $this->assertStringContainsString('occupant.occupied && !previousIdentities.has(occupant.identity)', $js);
        $this->assertStringContainsString("slot.classList.toggle('is-orbat-arrival', highlight.arrival)", $js);
        $this->assertStringContainsString('--orbat-change-rgb: 82, 190, 132', $css);
        $this->assertStringContainsString('[data-marking-row][data-slot-key]', $js);
        $this->assertStringContainsString('orbatHighlightDuration = 3200', $js);
        $this->assertStringContainsString('prefers-reduced-motion: reduce', $css);
        $this->assertStringContainsString('animation: orbat-slot-updated 3200ms', $css);
        $this->assertStringContainsString('animateOrbatOccupants(currentOrbat, changedKeys, false)', $js);
        $this->assertStringContainsString('animateOrbatOccupants(currentOrbat, changedKeys, true)', $js);
        $this->assertStringContainsString('duration: entering ? 160 : 90', $js);
        $this->assertStringContainsString('window.setTimeout(resolve, 110)', $js);
        $this->assertStringContainsString('patchOrbatGroups(currentOrbat, updatedOrbat)', $js);
        $this->assertStringContainsString('groupMarkup.get(oldCard) === markup', $js);
        $this->assertStringContainsString('Apuntando…', $js);
        $this->assertStringContainsString("logOrbatTiming('POST confirmado', mutationStarted)", $js);
        $this->assertStringContainsString("logOrbatTiming('GET fragmentos ORBAT', refreshStarted)", $js);
        $this->assertStringContainsString('[data-marking-exit-clear]', file_get_contents(public_path('css/event-orbat-markings.css')));
    }
}
