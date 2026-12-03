<?php

namespace Tests\Unit;

use Tests\TestCase;

class EnemyFactionEmblemsTest extends TestCase
{
    public function test_both_public_pages_share_army_emblems_and_country_flags(): void
    {
        $partial = file_get_contents(resource_path('views/partials/enemy-factions-collapsible.blade.php'));
        $this->assertStringContainsString('filled($army?->image) ? $army->image : $country?->image', $partial);
        $this->assertSame(2, substr_count($partial, 'class="event-detail__enemy-faction-army-icon"'));
        $this->assertStringContainsString('class="event-detail__enemy-faction-country-flag"', $partial);
        $this->assertStringContainsString('url($country->image)', $partial);
        foreach (['events', 'activities'] as $page) {
            $this->assertStringContainsString('partials.enemy-factions-collapsible', file_get_contents(resource_path("views/{$page}/show.blade.php")));
        }
    }
}
