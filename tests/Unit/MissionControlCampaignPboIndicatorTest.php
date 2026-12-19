<?php

namespace Tests\Unit;

use Tests\TestCase;

class MissionControlCampaignPboIndicatorTest extends TestCase
{
    public function test_campaign_pbo_indicator_accepts_verified_activity_pbo_without_relaxing_launch_rules(): void
    {
        $source = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));

        $this->assertStringContainsString(
            "\$campaignPboReady = (bool) (\$campaign['pbo_existe'] ?? false) || (bool) \$pboReady;",
            $source
        );
        $this->assertStringContainsString(
            "'pboReady' => \$isCampaign ? \$campaignPboReady : (bool) \$pboReady,",
            $source
        );
        $this->assertStringContainsString(
            "\$campaignReady = \$campaign && ! empty(\$campaign['pbo_existe']) && ! empty(\$campaign['progreso']);",
            $source
        );
        $this->assertStringContainsString(
            "'launchable' => \$this->isOperation(\$activity) && \$addonsReady && (\$isCampaign ? (bool) \$campaignReady : (bool) \$pboReady),",
            $source
        );
    }
}
