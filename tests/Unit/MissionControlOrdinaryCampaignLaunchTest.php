<?php

namespace Tests\Unit;

use Tests\TestCase;

class MissionControlOrdinaryCampaignLaunchTest extends TestCase
{
    public function test_persistent_campaign_never_falls_back_to_standard_profile(): void
    {
        $dashboard = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $monitor = file_get_contents(app_path('Services/MissionControl/MissionControlTelegramMonitor.php'));

        $this->assertStringContainsString('$isCampaign = (bool) $activity->campaign?->persistent;', $dashboard);
        $this->assertStringNotContainsString('$isCampaign = $isCampaign && is_array($campaign);', $dashboard);
        $this->assertStringContainsString("'campana_no_registrada'", $dashboard);
        $this->assertStringContainsString("\$payload['campana']", $dashboard);
        $this->assertStringContainsString("\$payload['pbo'] = ['nombre' => \$pbo['pbo_nombre']];", $dashboard);
        $this->assertStringContainsString('Campaña persistente no registrada en Mission Control', $monitor);
        $this->assertStringContainsString("], \$addonLines), 'missing'];", $monitor);
    }
}
