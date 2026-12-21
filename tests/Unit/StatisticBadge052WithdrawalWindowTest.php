<?php

namespace Tests\Unit;

use App\Services\Statistics\CommunityMetrics;
use Tests\TestCase;

final class StatisticBadge052WithdrawalWindowTest extends TestCase
{
    public function test_withdrawal_window_is_inclusive_and_stops_after_24_hours(): void
    {
        config(['app.timezone' => 'Europe/Madrid']);
        $event = '2026-09-23 20:00:00';
        self::assertFalse(CommunityMetrics::isUrgentWithdrawal($event, '2026-09-23 17:59:59'));
        self::assertTrue(CommunityMetrics::isUrgentWithdrawal($event, '2026-09-23 18:00:00'));
        self::assertTrue(CommunityMetrics::isUrgentWithdrawal($event, '2026-09-23 20:00:00'));
        self::assertTrue(CommunityMetrics::isUrgentWithdrawal($event, '2026-09-24 19:59:59'));
        self::assertTrue(CommunityMetrics::isUrgentWithdrawal($event, '2026-09-24 20:00:00'));
        self::assertFalse(CommunityMetrics::isUrgentWithdrawal($event, '2026-09-24 20:00:01'));
        self::assertFalse(CommunityMetrics::isUrgentWithdrawal($event, '2026-10-04 09:24:03'));
    }

    public function test_utc_database_timestamps_use_madrid_event_time(): void
    {
        config(['app.timezone' => 'UTC']);
        // In December, 20:00 Madrid corresponds to 19:00 UTC.
        $event = '2026-12-22 20:00:00';
        self::assertTrue(CommunityMetrics::isUrgentWithdrawal($event, '2026-12-22 17:00:00'));
        self::assertTrue(CommunityMetrics::isUrgentWithdrawal($event, '2026-12-23 19:00:00'));
        self::assertFalse(CommunityMetrics::isUrgentWithdrawal($event, '2026-12-23 19:00:01'));
        self::assertFalse(CommunityMetrics::isUrgentWithdrawal($event, '2026-12-22 16:59:59'));

        // During daylight saving time Madrid is UTC+2.
        $summerEvent = '2026-09-23 20:00:00';
        self::assertTrue(CommunityMetrics::isUrgentWithdrawal($summerEvent, '2026-09-23 16:00:00'));
        self::assertTrue(CommunityMetrics::isUrgentWithdrawal($summerEvent, '2026-09-24 18:00:00'));
        self::assertFalse(CommunityMetrics::isUrgentWithdrawal($summerEvent, '2026-09-24 18:00:01'));
    }
}
