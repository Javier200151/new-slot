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
        // A persistent campaign still needs its own registered PBO and saved progress.
        $this->assertStringContainsString(
            "\$campaignReady = \$campaign && ! empty(\$campaign['pbo_existe']) && ! empty(\$campaign['progreso']);",
            $source
        );
        // Hotfix 086: activity type is no longer a launch gate. Addons and the
        // appropriate PBO/campaign readiness checks remain mandatory.
        $this->assertStringContainsString(
            "'launchable' => \$addonsReady && (\$isCampaign ? (bool) \$campaignReady : (bool) \$pboReady),",
            $source
        );
        $this->assertStringContainsString(
            "\$addonsReady = \$addonIds !== [] && \$deletedIds === [] && \$missing === [];",
            $source
        );
        $this->assertStringNotContainsString(
            "'launchable' => \$this->isOperation(\$activity)",
            $source
        );
    }
}
