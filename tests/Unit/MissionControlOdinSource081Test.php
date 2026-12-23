<?php

namespace Tests\Unit;

use App\Models\Activity;
use App\Services\MissionControl\MissionControlOdinSource;
use Tests\TestCase;

class MissionControlOdinSource081Test extends TestCase
{
    public function test_exact_pbo_owner_uses_the_activity_odin_preference(): void
    {
        $a = new Activity(['pbo' => 'CO@24HC3_GLORIA.UMB_Colombia.pbo',
            'pbo_path' => 'activity-pbos/a/CO@24HC3_GLORIA.UMB_Colombia.pbo', 'odin_enabled' => true]);
        $this->assertSame($a, MissionControlOdinSource::uniqueOwner([$a], $a->pbo));
    }

    public function test_different_pbos_or_duplicate_owners_fail_closed(): void
    {
        $a = new Activity(['pbo' => 'Mision.Altis.pbo', 'pbo_path' => 'a/Mision.Altis.pbo', 'odin_enabled' => true]);
        $b = new Activity(['pbo' => 'Mision.Altis.pbo', 'pbo_path' => 'b/Mision.Altis.pbo', 'odin_enabled' => false]);
        $this->assertNull(MissionControlOdinSource::uniqueOwner([$a], 'Otra.Altis.pbo'));
        $this->assertNull(MissionControlOdinSource::uniqueOwner([$a, $b], 'Mision.Altis.pbo'));
        $this->assertNull(MissionControlOdinSource::uniqueOwner([], 'Mision.Altis.pbo'));
    }

    public function test_panel_uses_owner_for_the_checkbox_and_actual_launch(): void
    {
        $dashboard = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        $this->assertStringContainsString('MissionControlOdinSource::resolve($row)', $dashboard);
        $this->assertStringContainsString('MissionControlOdinSource::resolve($mission)', $page);
        $this->assertStringContainsString('panelLaunch($selection, $actor, $stopAcademies, $effectiveOdinOverride)', $page);
        $this->assertStringContainsString('request($payload, $effectiveOdinOverride, $client)', $page);
    }
}
