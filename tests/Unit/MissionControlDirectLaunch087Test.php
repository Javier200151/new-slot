<?php

namespace Tests\Unit;

use App\Services\MissionControl\MissionControlDashboard;
use Tests\TestCase;

final class MissionControlDirectLaunch087Test extends TestCase
{
    public function test_no_verified_physical_pbo_keeps_original_authority_and_warning(): void
    {
        $entry = ['id' => 'archivo:Daily_Routine.juju_sahatra.pbo', 'launchable' => false,
            'reason' => 'Ninguna actividad de la web usa este .pbo'];
        $row = ['id' => $entry['id'], 'archivo' => ['pbo' => 'Daily_Routine.juju_sahatra.pbo', 'pbo_existe' => false]];
        self::assertSame([$entry], MissionControlDashboard::directLaunchEntries([$entry], [$row]));
    }

    public function test_campaign_entry_is_never_rewritten_as_an_ordinary_launch(): void
    {
        $entry = ['id' => 'campana:pacific_shield', 'launchable' => true];
        self::assertSame([$entry], MissionControlDashboard::directLaunchEntries([$entry], []));
    }

    public function test_launch_uses_website_activity_pbo_addons_and_signed_direct_endpoint(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        $dashboard = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $client = file_get_contents(app_path('Services/MissionControl/MissionControlClient.php'));

        self::assertStringContainsString("'activity:'.\$activity->id", $dashboard);
        self::assertStringContainsString('MissionControlLaunchCatalog::entry($activity)', $dashboard);
        self::assertStringContainsString('ActivityAddons::names($activity)', $dashboard);
        self::assertStringContainsString("preg_match('/\\Aactivity:", $page);
        self::assertStringContainsString('->launchPayload(', $page);
        self::assertStringContainsString('$client->checkLaunch($payload)', $page);
        self::assertStringContainsString('$client->launch($payload)', $page);
        self::assertStringContainsString("'/servidores/operativos/lanzar'", $client);
        self::assertStringContainsString("'/servidores/operativos/comprobar'", $client);
    }

    public function test_existing_campaign_launch_and_odin_claiming_are_preserved(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        self::assertStringContainsString('$client->panelLaunch($selection', $page);
        self::assertStringContainsString('$odinPolicy->request(', $page);
        self::assertStringContainsString('$odinPolicy->cancel($odinLaunchId)', $page);
        self::assertStringContainsString("'campana_requiere_perfil'", $page);
    }
}
