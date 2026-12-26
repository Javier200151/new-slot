<?php

namespace Tests\Unit;

use App\Services\MissionControl\MissionControlDashboard;
use Tests\TestCase;

final class MissionControlPanel077Test extends TestCase
{
    public function test_new_campaign_without_progress_is_launchable_when_agent_allows_it(): void
    {
        $items = MissionControlDashboard::panelEntries([[ 'id' => 'evento:598',
            'nombre' => 'D+0. INTO THE BADLANDS',
            'fecha' => '2026-12-26T22:30:00+01:00', 'tipo' => 'OPERACIÓN', 'aviso' => null,
            'campana' => ['nombre' => 'INTO THE BADLANDS', 'pbo' => 'into_the_badlands_v1.tem_anizay.pbo',
                'pbo_existe' => true, 'nueva' => true, 'progreso' => null, 'addons' => ['@ace'], 'faltan' => []],
        ]]);
        $this->assertCount(1, $items);
        $this->assertTrue($items[0]['launchable']);
        $this->assertTrue($items[0]['campaignNew']);
        $this->assertStringContainsString('empieza de cero', $items[0]['saveInfo']);
        $this->assertSame('D+0. INTO THE BADLANDS', $items[0]['name']);
    }

    public function test_absent_campaign_uses_exact_agent_warning_and_cannot_launch(): void
    {
        $warning = 'Es de la campaña BALTIC FORTRESS, que todavía no está en Mission Control: pide a Pablo que la configure';
        $items = MissionControlDashboard::panelEntries([[
            'id' => 'evento:552', 'nombre' => 'BALTIC FORTRESS 4', 'aviso' => $warning,
            'campana_web' => ['id' => 5, 'nombre' => 'BALTIC FORTRESS'],
            'archivo' => ['pbo' => 'CO_BALTIC.Esseker.pbo', 'pbo_existe' => true, 'addons' => ['@ace']]
        ]]);
        $this->assertFalse($items[0]['launchable']);
        $this->assertSame($warning, $items[0]['reason']);
        $this->assertTrue($items[0]['campaignMissing']);
    }

    public function test_rejects_malformed_identifiers_in_supplied_list(): void
    {
        $this->assertSame([], MissionControlDashboard::panelEntries([
            ['id' => 'archivo:../../secret.pbo', 'nombre' => 'Malicioso'],
            ['id' => 'evento:0', 'nombre' => 'Invalido'],
        ]));
    }

    public function test_backend_uses_mission_control_panel_as_only_authority(): void
    {
        $dashboard = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        $client = file_get_contents(app_path('Services/MissionControl/MissionControlClient.php'));
        $this->assertStringContainsString('$this->client->panelMissions($refreshCatalog)', $dashboard);
        $this->assertStringContainsString('$client->panelLaunch($selection', $page);
        $this->assertStringContainsString("'/panel/misiones'", $client);
        $this->assertStringContainsString("'/panel/lanzar'", $client);
        // Hotfix 087: direct activity launches are preflighted and dispatched
        // through the existing signed endpoint; legacy campaign entries remain.
        $this->assertStringContainsString('$client->checkLaunch(', $page);
        $this->assertStringContainsString('$client->launch($payload)', $page);
    }
}
