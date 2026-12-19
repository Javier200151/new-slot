<?php

namespace Tests\Unit;

use App\Models\StatisticBadge;
use App\Services\Statistics\BadgeService;
use PHPUnit\Framework\TestCase;

class StatisticBadgeSavedFiltersTest extends TestCase
{
    public function test_new_badge_defaults_to_all_players_and_all_history(): void
    {
        $badge = new StatisticBadge(['metric' => 'operations']);
        self::assertSame([
            'period' => 'all', 'platform' => 0, 'activity_type' => 0,
            'map' => 0, 'campaign' => 0, 'status' => 0,
        ], BadgeService::badgeFilters($badge));
    }

    public function test_saved_badge_conditions_preserve_the_player_ranking_filters(): void
    {
        $badge = new StatisticBadge([
            'metric' => 'operations', 'filter_period' => '12m',
            'filter_platform' => 2, 'filter_activity_type' => 3,
            'filter_map' => 4, 'filter_campaign' => 5, 'filter_status' => 1,
        ]);
        self::assertSame([
            'period' => '12m', 'platform' => 2, 'activity_type' => 3,
            'map' => 4, 'campaign' => 5, 'status' => 1,
        ], BadgeService::badgeFilters($badge));
    }
}
