<?php

namespace Tests\Unit;

use Tests\TestCase;

final class OdinMissionControlIntegrationTest extends TestCase
{
    public function test_odin_policy_is_separate_from_existing_launcher_payload_and_override(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        $js = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        $dashboard = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        self::assertStringContainsString('?bool $ocapOverride = null, ?bool $odinOverride = null', $page);
        self::assertStringContainsString('$odinPolicy->request($payload, $odinOverride, $client)', $page);
        self::assertStringContainsString('$client->launch($payload)', $page);
        self::assertStringNotContainsString("\$payload['odin']", $page);
        self::assertStringNotContainsString("\$payload['launch_id']", $page);
        self::assertStringNotContainsString("\$payload['actividad']['odin']", $page);
        self::assertStringNotContainsString("\$payload['odin']", $dashboard);
        self::assertStringContainsString('command.ocapOverride ?? null,command.odinOverride ?? null', $js);
        self::assertStringContainsString('this.ocapOverride = null; this.odinOverride = null;', $js);
        self::assertStringContainsString('Grabar actividad con ODIN', $view);
        self::assertStringNotContainsString('command.odinProfile ?? null', $js);
        self::assertStringNotContainsString('sqa-odin-profile', $view);
        self::assertStringContainsString('missionControlProfile()', $page);
        self::assertStringContainsString('missionControlProfile()', $dashboard);
        self::assertStringNotContainsString('?string $odinProfile', $page);
        self::assertStringContainsString('odinProfileComplete', $view);
        self::assertStringContainsString('$odinProfile], JSON_INVALID_UTF8_SUBSTITUTE)', $page);
        self::assertStringNotContainsString("\$payload['odin_profile']", $page);
        self::assertStringNotContainsString("\$payload['odin_profile']", $dashboard);
    }
}
