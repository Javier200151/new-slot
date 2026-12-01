<?php

namespace Tests\Unit;

use Tests\TestCase;

class PublicFloatingPanelsTest extends TestCase
{
    public function test_desktop_panels_can_collapse_without_removing_their_handles(): void
    {
        $header = file_get_contents(resource_path('views/partials/public-header.blade.php'));
        $community = file_get_contents(public_path('css/community-raffles.css'));
        $quick = file_get_contents(public_path('js/quick-access.js'));
        $quickCss = file_get_contents(public_path('css/quick-access.css'));
        $jump = file_get_contents(public_path('js/event-jump-nav.js'));
        $jumpCss = file_get_contents(public_path('css/event-jump-nav.css'));
        $this->assertStringContainsString('var desktopOpen = true', $header);
        $this->assertStringContainsString('var mobileOpen = false', $header);
        $this->assertStringContainsString('link.inert = !open', $header);
        $this->assertStringContainsString('.sqa-community-shortcuts__item.is-collapsed', $community);
        $this->assertStringContainsString("bar.classList.toggle('is-desktop-collapsed')", $quick);
        $this->assertStringContainsString('links.inert = !expanded', $quick);
        $this->assertStringContainsString('.sqa-quick-access--right.is-desktop-collapsed', $quickCss);
        $this->assertStringContainsString("nav.classList.toggle('is-collapsed')", $jump);
        $this->assertStringContainsString('.event-jump-nav.is-collapsed', $jumpCss);
    }
}
