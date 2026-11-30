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

    public function test_launcher_panel_displays_configured_ocap_in_selection_and_confirmation(): void
    {
        $view = file_get_contents(resource_path('views/filament/pages/servidores-juego.blade.php'));
        $js = file_get_contents(public_path('js/filament-game-servers-control.js'));
        $this->assertStringContainsString('ocapLabel(displayActivity)', $view);
        $this->assertStringContainsString('OCAP activado', $js);
        $this->assertStringContainsString('OCAP desactivado', $js);
        $this->assertStringContainsString("['OCAP',this.ocapLabel({ocap:this.effectiveOcap})", $js);
    }
}
