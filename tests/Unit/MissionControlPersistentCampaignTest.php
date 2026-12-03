<?php

namespace Tests\Unit;

use Tests\TestCase;

class MissionControlPersistentCampaignTest extends TestCase
{
    public function test_only_persistent_campaigns_use_saved_progress_and_campaign_launch(): void
    {
        $source = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $this->assertStringContainsString('$isCampaign = (bool) $activity->campaign?->persistent;', $source);
        $this->assertStringContainsString('if ($activity->campaign?->persistent) {', $source);
        $this->assertStringContainsString('if (! $local?->persistent) { continue; }', $source);
        $this->assertStringNotContainsString('$isCampaign = $activity->campaign_id !== null;', $source);
        $this->assertStringNotContainsString('if ($activity->campaign_id) {', $source);
        $this->assertStringContainsString("\$payload['pbo'] = ['nombre' => \$pbo['pbo_nombre']];", $source);
    }
}
