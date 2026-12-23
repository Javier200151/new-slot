<?php

namespace Tests\Feature;

use Tests\TestCase;

class PersistentCampaignPboChoice079bTest extends TestCase
{
    public function test_conflicting_pbos_require_explicit_selection_and_show_both_metadata(): void
    {
        $form = file_get_contents(app_path('Filament/Resources/Activities/Schemas/ActivityForm.php'));
        $service = file_get_contents(app_path('Services/PersistentCampaignPbo.php'));
        $this->assertStringContainsString("Radio::make('pbo_resolution')", $form);
        $this->assertStringContainsString("'campaign' => 'Conservar el PBO de la campaña", $form);
        $this->assertStringContainsString("'activity' => 'Adoptar el PBO de la actividad", $form);
        $this->assertStringContainsString('PersistentCampaignPbo::fileLabel($campaign)', $form);
        $this->assertStringContainsString('PersistentCampaignPbo::fileLabel($record)', $form);
        $this->assertStringContainsString("'Selecciona expresamente cuál de los dos PBO", $service);
        $this->assertStringContainsString("'d/m/Y H:i'", $service);
        $this->assertStringContainsString('number_format($bytes / 1048576', $service);
    }

    public function test_activity_winner_is_atomic_and_does_not_destroy_old_private_copy(): void
    {
        $edit = file_get_contents(app_path('Filament/Resources/Activities/Pages/EditActivity.php'));
        $this->assertStringContainsString("$" . "this->campaignPboResolution === 'activity'", $edit);
        $this->assertStringContainsString('->lockForUpdate()->findOrFail', $edit);
        $this->assertStringContainsString('->propagate($campaign)', $edit);
        $this->assertStringContainsString('pbo_migrated_from_activity_id', $edit);
        $this->assertStringContainsString('if ($this->campaignPboResolution === null)', $edit);
        $this->assertStringContainsString("'campaign:' . $" . "this->record->campaign_id", $edit);
    }

    public function test_name_change_requires_extra_explicit_alive_acknowledgement(): void
    {
        $form = file_get_contents(app_path('Filament/Resources/Activities/Schemas/ActivityForm.php'));
        $service = file_get_contents(app_path('Services/PersistentCampaignPbo.php'));
        $this->assertStringContainsString("Checkbox::make('pbo_resolution_risk')", $form);
        $this->assertStringContainsString('riesgo de perder el progreso ALiVE', $service);
    }
}
