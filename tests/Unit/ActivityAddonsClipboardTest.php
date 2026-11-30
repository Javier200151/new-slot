<?php

namespace Tests\Unit;

use Tests\TestCase;

class ActivityAddonsClipboardTest extends TestCase
{
    public function test_editor_reuses_plain_text_import_and_exports_current_selection(): void
    {
        $source = file_get_contents(app_path('Filament/Resources/Activities/Pages/EditActivity.php'));
        $this->assertStringContainsString("Action::make('exportAddonsText')", $source);
        $this->assertStringContainsString("->label('Importar texto')", $source);
        $this->assertStringContainsString("navigator.clipboard.writeText", $source);
        $this->assertStringContainsString("->implode(\"\\n\")", $source);
        $this->assertStringContainsString("\$set('addons_text', \$text)", $source);
        $this->assertStringNotContainsString("Action::make('importAddonsJson')", $source);
        $this->assertStringNotContainsString("Action::make('exportAddonsJson')", $source);
        $this->assertStringContainsString("Action::make('downloadAddonsHtml')", $source);
    }
}
