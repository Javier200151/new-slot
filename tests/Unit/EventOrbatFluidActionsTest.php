<?php

namespace Tests\Unit;

use Tests\TestCase;

class EventOrbatFluidActionsTest extends TestCase
{
    public function test_refresh_rebinds_markings_and_departure_uses_async_submit(): void
    {
        $js = file_get_contents(public_path('js/events.js'));
        $markings = file_get_contents(public_path('js/event-orbat-markings.js'));
        $this->assertStringContainsString('sqa:orbat-refreshed', $js);
        $this->assertStringContainsString("document.addEventListener('sqa:orbat-refreshed', initializeEventOrbatMarkings)", $markings);
        $this->assertStringContainsString('form.requestSubmit()', $js);
        $this->assertStringContainsString("form.matches('[data-orbat-mutation]')", $js);
        $this->assertStringContainsString('expected_target_user_id', $js);
    }
}
