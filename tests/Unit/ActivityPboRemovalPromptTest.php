<?php

namespace Tests\Unit;

use Tests\TestCase;

class ActivityPboRemovalPromptTest extends TestCase
{
    public function test_removal_reuses_save_prompt_without_automatic_save(): void
    {
        $form = file_get_contents(app_path('Filament/Resources/Activities/Schemas/ActivityForm.php'));
        $trait = file_get_contents(app_path('Filament/Resources/Activities/Pages/Concerns/ConfirmsPboReplacement.php'));
        $js = file_get_contents(public_path('js/filament-pbo-save-prompt.js'));
        $this->assertStringContainsString('blank(array_filter($files))', $form);
        $this->assertStringContainsString('$livewire->notifyPboRemoved()', $form);
        $this->assertStringContainsString("dispatch('sqa-activity-pbo-removed')", $trait);
        $this->assertStringContainsString("'sqa-activity-pbo-removed', event => showPrompt(event, true)", $js);
        $this->assertStringContainsString('antes de subir otro PBO', $js);
    }
}
