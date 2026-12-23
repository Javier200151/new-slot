<?php

namespace Tests\Unit;

use Tests\TestCase;

final class OdinMissionControlIntegrationTest extends TestCase
{
    public function test_odin_ledger_is_reserved_for_real_web_activity_before_panel_launch(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        $js = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        self::assertStringContainsString('$odinPolicy->request($payload, $effectiveOdinOverride, $client)', $page);
        self::assertStringContainsString('$client->panelLaunch($selection, $actor, $stopAcademies, $effectiveOdinOverride)', $page);
        self::assertStringContainsString('MissionControlOdinSource::resolve($mission)', $page);
        self::assertStringContainsString('$odinOwner !== null && $odinOverride === null', $page);
        self::assertStringContainsString('(bool) $odinOwner->odin_enabled : $odinOverride', $page);
        self::assertStringContainsString('$odinPolicy->cancel($odinLaunchId)', $page);
        self::assertStringContainsString('this.odinOverride = null;', $js);
        self::assertStringContainsString('Grabar con ODIN', $view);
        self::assertStringNotContainsString('Grabar con OCAP', $view);
        self::assertStringNotContainsString('command.odinProfile ?? null', $js);
        self::assertStringContainsString('missionControlProfile()', $page);
    }
}
