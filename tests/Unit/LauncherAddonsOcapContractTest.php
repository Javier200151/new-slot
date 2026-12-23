<?php

namespace Tests\Unit;

use App\Models\Activity;
use App\Support\ActivityAddons;
use Tests\TestCase;

class LauncherAddonsOcapContractTest extends TestCase
{
    public function test_empty_addons_are_returned_without_catalog_query(): void
    {
        $activity = new Activity(['addons' => [], 'ocap' => false]);
        $activity->id = 17;
        $activity->setRelation('platform', null);
        $activity->setRelation('activityType', null);
        $this->assertSame([17 => []], ActivityAddons::namesForActivities([$activity]));
    }

    public function test_panel_uses_mission_control_list_instead_of_local_addon_checks(): void
    {
        $dashboard = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $client = file_get_contents(app_path('Services/MissionControl/MissionControlClient.php'));
        $this->assertStringContainsString('$this->client->panelMissions($refreshCatalog)', $dashboard);
        $this->assertStringContainsString('panelLaunch(', $client);
    }
}
