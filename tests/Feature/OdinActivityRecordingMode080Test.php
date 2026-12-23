<?php

namespace Tests\Feature;

use Tests\TestCase;

class OdinActivityRecordingMode080Test extends TestCase
{
    public function test_activity_form_has_one_odin_toggle_and_no_recording_mode_selector(): void
    {
        $form = file_get_contents(app_path('Filament/Resources/Activities/Schemas/ActivityForm.php'));
        self::assertIsString($form);
        self::assertStringContainsString("Toggle::make('odin_enabled')", $form);
        self::assertStringNotContainsString("Select::make('odin_mode')", $form);
        self::assertStringNotContainsString('Global recomendado en operativos normales', $form);
        self::assertStringContainsString("Toggle::make('respawn')", $form);
        self::assertStringContainsString("Toggle::make('jip')", $form);
    }

    public function test_replay_catalog_remains_tactical_by_default_and_replay_filters_private_global_samples(): void
    {
        $catalog = file_get_contents(app_path('Services/Odin/OdinCatalog.php'));
        $mode = file_get_contents(app_path('Services/Odin/OdinReplayMode.php'));
        self::assertIsString($catalog);
        self::assertIsString($mode);
        self::assertStringContainsString("'odin_mode' => 'tactical'", $catalog);
        self::assertStringContainsString("ODIN GLOBAL ", $mode);
        self::assertStringContainsString('fpassthru($stream)', $mode);
    }
}
