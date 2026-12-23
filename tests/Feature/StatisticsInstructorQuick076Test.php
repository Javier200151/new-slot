<?php

namespace Tests\Feature;

use App\Services\Statistics\MetricCatalog;
use Tests\TestCase;

final class StatisticsInstructorQuick076Test extends TestCase
{
    public function test_instructor_quick_link_uses_existing_slot_based_metric_and_all_history(): void
    {
        $quick = file_get_contents(resource_path('views/statistics/quick.blade.php'));
        self::assertIsString($quick);
        self::assertStringContainsString('Instrucciones impartidas por usuario (histórico, sin ceros)', $quick);
        self::assertStringContainsString("'extra_metric'=>'courses_taught','period'=>'all','sort'=>'desc'", $quick);
        self::assertSame('Actividades como instructor', MetricCatalog::PLAYER['courses_taught'][0]);
    }

    public function test_instructor_ranking_is_not_capped_and_excludes_zero(): void
    {
        $controller = file_get_contents(app_path('Http/Controllers/PublicStatisticsController.php'));
        self::assertIsString($controller);
        self::assertStringContainsString("if (\$extraMetric === 'courses_taught')", $controller);
        self::assertStringContainsString("(float) \$row['total'] > 0", $controller);
        $view = file_get_contents(resource_path('views/statistics/explorer-metrics.blade.php'));
        self::assertStringContainsString("['courses', 'courses_taught']", $view);
    }
}
