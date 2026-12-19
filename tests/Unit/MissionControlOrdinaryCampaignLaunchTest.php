<?php

namespace Tests\Unit;

use Tests\TestCase;

class MissionControlOrdinaryCampaignLaunchTest extends TestCase
{
    public function test_unregistered_web_campaigns_use_regular_pbo_launch_without_saved_progress(): void
    {
        $dashboard = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $monitor = file_get_contents(app_path('Services/MissionControl/MissionControlTelegramMonitor.php'));

        $this->assertStringContainsString('$isCampaign = $isCampaign && is_array($campaign);', $dashboard);
        $this->assertStringContainsString('collect($this->client->campaigns())->contains(', $dashboard);
        $this->assertStringContainsString('if ($registered) {', $dashboard);
        $this->assertStringContainsString("\$payload['pbo'] = ['nombre' => \$pbo['pbo_nombre']];", $dashboard);
        $this->assertStringContainsString('if (is_array($found)) {', $monitor);
        $this->assertStringContainsString('if ($campaigns === null)', $monitor);
        $this->assertStringNotContainsString('Campaña no configurada en Mission Control.', $monitor);
    }
}
