<?php

namespace Tests\Feature;

use Tests\TestCase;

class PersistentCampaignPboOwner079Test extends TestCase
{
    public function test_persistent_only_owns_shared_upload_and_nonpersistent_remains_independent(): void
    {
        $form = file_get_contents(app_path('Filament/Resources/Activities/Schemas/ActivityForm.php'));
        $campaign = file_get_contents(app_path('Filament/Resources/Campaigns/Schemas/CampaignForm.php'));
        $service = file_get_contents(app_path('Services/PersistentCampaignPbo.php'));
        $this->assertStringContainsString('Ir a la campaña para editar el PBO', $form);
        $this->assertStringContainsString('PersistentCampaignPbo::campaignKey', $form);
        $this->assertStringContainsString('PBO de la campaña persistente', $campaign);
        $this->assertStringContainsString('(bool) $get(\'persistent\')', $campaign);
        $this->assertStringContainsString("where('persistent', true)", $service);
        $this->assertStringContainsString("'activity:' . " . '$activity->getKey()', $service);
    }

    public function test_existing_campaign_uses_latest_activity_and_retains_independent_data(): void
    {
        $script = file_get_contents(database_path('migrations/2026_12_24_010000_move_persistent_campaign_pbo_to_campaign.php'));
        $this->assertStringContainsString("where('persistent', true)", $script);
        $this->assertStringContainsString("orderByDesc('id')", $script);
        $this->assertStringContainsString("pbo_migrated_from_activity_id", $script);
        $this->assertStringNotContainsString('Storage::delete(', $script);
    }

    public function test_campaign_save_uses_atomic_propagation_and_confirm_prompt(): void
    {
        $page = file_get_contents(app_path('Filament/Resources/Campaigns/Pages/EditCampaign.php'));
        $prompt = file_get_contents(public_path('js/filament-pbo-save-prompt.js'));
        $this->assertStringContainsString('DB::transaction', $page);
        $this->assertStringContainsString('->propagate($record)', $page);
        $this->assertStringContainsString('assertPboReplacementApproved', $page);
        $this->assertStringContainsString("campaign ? 'Guardar campaña'", $prompt);
        $this->assertStringContainsString('sqa-activity-pbo-removed', $prompt);
    }
}
