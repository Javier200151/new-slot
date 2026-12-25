<?php

namespace Tests\Unit;

use App\Services\MissionControl\MissionControlOdinSource;
use Tests\TestCase;

final class MissionControlActivitySearch082Test extends TestCase
{
    public function test_folder_entry_uses_only_an_exact_agent_pbo(): void
    {
        $pbo = 'CO@24HC3_GLORIA_INMARCESIBLE.UMB_Colombia.pbo';
        $row = ['id' => 'archivo:'.$pbo, 'archivo' => ['pbo' => $pbo]];
        self::assertSame($pbo, MissionControlOdinSource::folderFilename($row));
        self::assertNull(MissionControlOdinSource::folderFilename(['id' => 'archivo:otro.pbo', 'archivo' => ['pbo' => $pbo]]));
        self::assertSame($pbo, MissionControlOdinSource::folderFilename($row + ['actividad' => ['id' => 259, 'nombre' => 'GLORIA INMARCESIBLE']]));
        self::assertSame($pbo, MissionControlOdinSource::folderFilename($row + ['actividad' => ['id' => 999, 'nombre' => 'Otra']]));
        self::assertNull(MissionControlOdinSource::folderFilename(['id' => 'evento:259', 'actividad' => ['id' => 259], 'archivo' => ['pbo' => $pbo]]));
        self::assertNull(MissionControlOdinSource::folderFilename(['id' => 'archivo:../../otra.pbo', 'archivo' => ['pbo' => '../../otra.pbo']]));
    }

    public function test_real_mission_control_row_with_embedded_activity_is_supported(): void
    {
        $pbo = 'CO@24HC3_GLORIA_INMARCESIBLE.UMB_Colombia.pbo';
        $mission = [
            'id' => 'archivo:'.$pbo,
            'nombre' => 'CO@24HC3_GLORIA_INMARCESIBLE.UMB_Colombia',
            'actividad' => ['id' => 259, 'nombre' => 'GLORIA INMARCESIBLE'],
            'archivo' => ['pbo' => $pbo],
        ];
        self::assertSame($pbo, MissionControlOdinSource::folderFilename($mission));
        // An embedded activity id is merely a hint: the resolver still checks
        // actual database ownership of the exact PBO.
    }

    public function test_web_search_uses_activity_name_but_launch_keeps_agent_identifier(): void
    {
        $adapter = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $search = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        $page = file_get_contents(app_path('Filament/Pages/ServidoresJuego.php'));
        self::assertStringContainsString("'name' => \$activityLinked && \$group === 'folder' ? (string) \$odinOwner->name", $adapter);
        self::assertStringContainsString('a.activityName', $search);
        self::assertStringContainsString('Actividad vinculada', $view);
        self::assertStringContainsString('Editar actividad en Filament', $view);
        self::assertStringContainsString("'id' => \$row['id']", $adapter);
        self::assertStringContainsString('$client->panelLaunch($selection', $page);
    }

    public function test_addon_status_is_not_falsely_reported_as_installed(): void
    {
        $adapter = file_get_contents(app_path('Services/MissionControl/MissionControlDashboard.php'));
        $search = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        self::assertStringContainsString('ActivityAddons::names($odinOwner)', $adapter);
        self::assertStringContainsString('Mission Control no ha confirmado estos addons', $search);
        self::assertStringContainsString('Sin verificar', $view);
    }
}
