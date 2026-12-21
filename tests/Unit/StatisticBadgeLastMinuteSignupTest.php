<?php

namespace Tests\Unit;

use App\Services\Statistics\CommunityMetrics;
use App\Services\Statistics\MetricCatalog;
use Tests\TestCase;

class StatisticBadgeLastMinuteSignupTest extends TestCase
{
    public function test_window_is_inclusive_and_excludes_other_times(): void
    {
        config()->set('app.timezone', 'Europe/Madrid');
        $event = '2026-12-22 20:00:00';
        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-22 19:30:00'));
        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-22 20:00:00'));
        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-22 20:30:00'));
        $this->assertFalse(CommunityMetrics::isLastMinuteSignup($event, '2026-12-22 19:29:59'));
        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-22 20:30:01'));
        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-23 09:00:00'));

        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-23 20:00:00'));
        $this->assertFalse(CommunityMetrics::isLastMinuteSignup($event, '2026-12-23 20:00:01'));
        $this->assertFalse(CommunityMetrics::isLastMinuteSignup($event, '2026-09-14 01:04:56'));
        $this->assertFalse(CommunityMetrics::isLastMinuteSignup($event, '2027-01-14 01:04:56'));

        // DB timestamps in UTC must still be compared against the local event time.
        config()->set('app.timezone', 'UTC');
        // 20:00 Madrid = 19:00 UTC in December; cutoff is 19:30 Madrid = 18:30 UTC.
        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-22 18:30:00'));
        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-22 19:30:01'));
        $this->assertFalse(CommunityMetrics::isLastMinuteSignup($event, '2026-12-22 18:29:59'));
        $this->assertTrue(CommunityMetrics::isLastMinuteSignup($event, '2026-12-23 19:00:00'));
        $this->assertFalse(CommunityMetrics::isLastMinuteSignup($event, '2026-12-23 19:00:01'));
    }

    public function test_new_metric_is_officially_available_for_badges(): void
    {
        $this->assertSame('web', MetricCatalog::PLAYER['last_minute_signups'][2]);
        $this->assertSame('Addons no utilizados (0 usos)', MetricCatalog::GENERAL['addons_unused']);
    }

    public function test_unused_addons_are_zero_not_missing(): void
    {
        $counts = CommunityMetrics::addonCountsIncludingUnused(
            [1 => '@USADO', 2 => '@NO_USADO'], ['@USADO' => 5]
        );
        $this->assertSame(['@USADO' => 5, '@NO_USADO' => 0], $counts);
    }
}
