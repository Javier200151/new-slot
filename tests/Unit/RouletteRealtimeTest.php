<?php

namespace Tests\Unit;

use App\Models\CommunityRouletteRoom;
use App\Services\OrbatRealtime;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

class RouletteRealtimeTest extends TestCase
{
    public function test_disabled_transport_never_broadcasts_roulette_changes(): void
    {
        config(['orbat_realtime.enabled' => false]);
        Broadcast::shouldReceive('connection')->never();
        app(OrbatRealtime::class)->rouletteChanged(449);
    }

    public function test_realtime_replaces_event_roulette_polling_and_preserves_fallback(): void
    {
        $events = file_get_contents(public_path('js/events.js'));
        $transport = file_get_contents(public_path('js/event-orbat-realtime.js'));
        $model = file_get_contents(app_path('Models/CommunityRouletteRoom.php'));
        $scheduler = file_get_contents(base_path('routes/console.php'));
        $this->assertStringContainsString("message.event === 'roulette.changed'", $transport);
        $this->assertStringContainsString('setConnected(true)', $transport);
        $this->assertStringContainsString('if (realtimeConnected() || document.hidden) return;', $events);
        $this->assertStringContainsString('if (event.detail?.connected) stopFallback()', $events);
        $this->assertStringContainsString("wasChanged(['status', 'active_key'])", $model);
        $this->assertStringContainsString('community-roulette-lifecycle', $scheduler);
        $this->assertStringContainsString('fragments.roulette_room_id', $events);
    }
}
