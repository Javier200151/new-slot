<?php

namespace Tests\Unit;

use App\Services\OrbatRealtime;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

class OrbatRealtimePilotTest extends TestCase
{
    public function test_disabled_pilot_does_not_broadcast(): void
    {
        config(['orbat_realtime.enabled' => false]);
        Broadcast::shouldReceive('connection')->never();
        $service = app(OrbatRealtime::class);
        $this->assertFalse($service->enabled());
        $service->changed(1);
    }

    public function test_browser_does_not_poll_when_no_changes_are_pending(): void
    {
        $js = file_get_contents(public_path('js/event-orbat-realtime.js'));
        $this->assertStringNotContainsString('setInterval(', $js);
        $this->assertStringContainsString('if (!pending || running || refreshTimer || document.hidden || stopped) return;', $js);
        $this->assertStringContainsString('orbat.changed', $js);
        $this->assertStringContainsString('sqa:orbat-remote-change', $js);
    }
}
