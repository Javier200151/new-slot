<?php

namespace Tests\Unit;

use Tests\TestCase;

class MissionControlOcapOverrideTest extends TestCase
{
    public function test_exception_is_local_to_launch_and_requires_agent_confirmation(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        $js = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        $this->assertStringContainsString('?bool $ocapOverride = null', $page);
        $this->assertStringContainsString('$ocapEnabled = $ocapOverride ?? $ocapDefault;', $page);
        $this->assertMatchesRegularExpression('~if\s*\(\$ocapException\)\s*\{\s*\$payload\[\'ocap\'\]\s*=\s*\$ocapEnabled\s*;~', $page);
        $this->assertStringContainsString("'server_ocap_override_requested'", $page);
        $this->assertStringContainsString("\$preflight['ocap'] !== \$ocapEnabled", $page);
        $this->assertStringContainsString("'ocap_no_confirmado'", $page);
        $this->assertStringContainsString('command.ocapOverride ?? null', $js);
        $this->assertStringContainsString('this.selectedId = activity.id; this.ocapOverride = null;', $js);
        $this->assertStringContainsString('Cambio excepcional. No modifica la actividad.', $view);
    }
}
