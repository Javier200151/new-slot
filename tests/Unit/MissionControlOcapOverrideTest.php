<?php

namespace Tests\Unit;

use Tests\TestCase;

class MissionControlOcapOverrideTest extends TestCase
{
    public function test_exception_is_local_to_launch_and_sends_effective_checkbox(): void
    {
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        $js = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        $this->assertStringContainsString('?bool $ocapOverride = null', $page);
        $this->assertStringContainsString('$ocapEnabled = $ocapOverride ?? $ocapDefault;', $page);
        $this->assertStringContainsString("\$payload['ocap'] = \$ocapEnabled;", $page);
        $this->assertStringContainsString("\$payload['actividad']['ocap'] = \$ocapEnabled;", $page);
        $this->assertStringNotContainsString("! array_key_exists('ocap', \$preflight)", $page);
        $this->assertStringContainsString('window.confirm(value', $js);
        $this->assertStringContainsString('input.checked = this.effectiveOcap', $js);
        $this->assertStringContainsString("'server_ocap_override_requested'", $page);
        $this->assertStringContainsString("\$preflight['ocap'] !== \$ocapEnabled", $page);
        $this->assertStringContainsString("'ocap_no_confirmado'", $page);
        $this->assertStringContainsString('command.ocapOverride ?? null', $js);
        $this->assertStringContainsString('this.selectedId = activity.id; this.ocapOverride = null;', $js);
        $this->assertStringContainsString('<span>Grabar con OCAP</span>', $view);
        $this->assertStringContainsString("hasOcapException ? 'Cambio solo para este arranque: ' : ''", $view);
        $this->assertStringContainsString("selectedActivity?.ocap ? 'La actividad lleva OCAP.' : 'La actividad no lleva OCAP.'", $view);
        $this->assertStringContainsString('@click="ocapOverride = null">Restaurar configuración de la actividad', $view);
    }
}
