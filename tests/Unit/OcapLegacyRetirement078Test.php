<?php

namespace Tests\Unit;

use Tests\TestCase;

class OcapLegacyRetirement078Test extends TestCase
{
    public function test_new_activity_and_type_are_opted_out_of_ocap(): void
    {
        $activity = file_get_contents(base_path('app/Filament/Resources/Activities/Pages/CreateActivity.php'));
        $type = file_get_contents(base_path('app/Filament/Resources/ActivityTypes/Pages/CreateActivityType.php'));

        self::assertStringContainsString('$data[\'ocap\'] = false', $activity);
        self::assertStringContainsString('$data[\'supports_ocap\'] = false', $type);
    }

    public function test_edit_keeps_legacy_values_and_urls_untouched(): void
    {
        $activity = file_get_contents(base_path('app/Filament/Resources/Activities/Pages/EditActivity.php'));
        $type = file_get_contents(base_path('app/Filament/Resources/ActivityTypes/Pages/EditActivityType.php'));
        $normalizer = file_get_contents(base_path('app/Support/ActivityTypeConfiguration.php'));
        $event = file_get_contents(base_path('app/Filament/Resources/Events/Schemas/EventForm.php'));

        self::assertStringContainsString("unset($"."data['ocap'])", $activity);
        self::assertStringContainsString("unset($"."data['supports_ocap'])", $type);
        self::assertStringNotContainsString("$"."data['ocap_url'] = null", $normalizer);
        self::assertStringNotContainsString("$"."set('ocap_url', null)", $event);
    }

    public function test_public_pages_and_activity_forms_have_no_visible_ocap_option(): void
    {
        foreach ([
            'resources/views/activities/index.blade.php',
            'resources/views/activities/show.blade.php',
            'resources/views/events/show.blade.php',
            'resources/views/events/partials/card.blade.php',
            'app/Filament/Resources/Activities/Schemas/ActivityForm.php',
            'app/Filament/Resources/ActivityTypes/Schemas/ActivityTypeForm.php',
            'app/Filament/Resources/Events/Schemas/EventForm.php',
        ] as $file) {
            $content = file_get_contents(base_path($file));
            self::assertStringNotContainsString('>OCAP<', $content, $file);
            self::assertStringNotContainsString("Toggle::make('ocap')", $content, $file);
            self::assertStringNotContainsString("Toggle::make('supports_ocap')", $content, $file);
            self::assertStringNotContainsString("TextInput::make('ocap_url')", $content, $file);
        }
    }
}
