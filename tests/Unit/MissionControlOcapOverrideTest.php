<?php

namespace Tests\Unit;

use Tests\TestCase;

class MissionControlOcapOverrideTest extends TestCase
{
    public function test_ocap_is_retired_from_panel_but_historical_data_is_untouched(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        $js = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        $client = file_get_contents(app_path('Services/MissionControl/MissionControlClient.php'));
        $this->assertStringNotContainsString('Grabar con OCAP', $view);
        $this->assertStringNotContainsString('ocapLabel(', $js);
        $this->assertStringNotContainsString("$"."payload['ocap']", $page);
        $this->assertStringNotContainsString('OCAP solicitado', $page);
        $this->assertStringContainsString('panelLaunch(', $page);
        $this->assertStringContainsString("'/panel/lanzar'", $client);
    }
}
