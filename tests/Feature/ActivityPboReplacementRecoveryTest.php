<?php

namespace Tests\Feature;

use App\Filament\Resources\Activities\Pages\Concerns\ConfirmsPboReplacement;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Tests\TestCase;

class ActivityPboReplacementRecoveryTest extends TestCase
{
    public function test_only_the_pending_path_from_this_form_is_authorized(): void
    {
        Storage::fake('local');
        $page = new class {
            use ConfirmsPboReplacement;
            public function stored(string $path, string $uploadKey = 'upload-1'): void { $this->rememberStoredPbo($path, $uploadKey); }
        };
        $path = 'activity-pbos/123e4567-e89b-12d3-a456-426614174000/mission.Tanoa.pbo';
        $other = 'activity-pbos/123e4567-e89b-12d3-a456-426614174001/mission.Tanoa.pbo';
        Storage::disk('local')->put($path, 'one');
        Storage::disk('local')->put($other, 'two');
        self::assertFalse($page->isPendingPboPath($path));
        $page->stored($path);
        self::assertTrue($page->isPendingPboPath($path));
        self::assertFalse($page->isPendingPboPath($other));
        $page->approvedPboReplacementName = 'mission.Tanoa.pbo';
        $page->stored($path);
        self::assertSame('mission.Tanoa.pbo', $page->approvedPboReplacementName);
        $page->stored($other, 'upload-2');
        self::assertNull($page->approvedPboReplacementName);
        self::assertFalse($page->isPendingPboPath($path));
        self::assertTrue($page->isPendingPboPath($other));
        $page->stored($path);
        Storage::disk('local')->delete($path);
        self::assertFalse($page->isPendingPboPath($path));
        foreach (['pendingPboPath', 'approvedPboReplacementName', 'pendingPboUploadKey'] as $name) {
            self::assertNotEmpty((new \ReflectionProperty($page, $name))->getAttributes(Locked::class));
        }
    }

    public function test_replacement_action_is_resolvable_without_a_hidden_header_button(): void
    {
        $method = new \ReflectionMethod(\App\Filament\Resources\Activities\Pages\EditActivity::class, 'approvePboReplacementAction');
        self::assertTrue($method->isPublic());
        $source = file_get_contents(app_path('Filament/Resources/Activities/Pages/Concerns/ConfirmsPboReplacement.php'));
        self::assertStringNotContainsString('->hidden()', $source);
        self::assertStringContainsString("mountAction('approvePboReplacement'", $source);
    }
}
