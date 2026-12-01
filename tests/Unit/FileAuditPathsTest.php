<?php

namespace Tests\Unit;

use App\Services\FileAuditService;
use Tests\TestCase;

class FileAuditPathsTest extends TestCase
{
    public function test_only_relative_storage_paths_are_recognized(): void
    {
        $this->assertSame(['activity-pbos/abc/demo.Altis.pbo'], FileAuditService::paths('activity-pbos/abc/demo.Altis.pbo'));
        $this->assertSame(['events/1/a.jpg'], FileAuditService::paths(['events/1/a.jpg', 'https://example.org/a.jpg', 'events/1/a.jpg']));
        $this->assertSame([], FileAuditService::paths('../private/password.txt'));
        $this->assertSame([], FileAuditService::paths('document.pdf'));
        $this->assertSame(['activities/briefings/a.png'], FileAuditService::paths('{"image":"activities/briefings/a.png"}'));
    }

    public function test_upload_and_delete_hooks_use_the_existing_audit_log(): void
    {
        $provider = file_get_contents(app_path('Providers/AppServiceProvider.php'));
        $this->assertStringContainsString('saveUploadedFileUsing', $provider);
        $this->assertStringContainsString('getClientOriginalName()', $provider);
        $service = file_get_contents(app_path('Services/FileAuditService.php'));
        foreach (['file_uploaded', 'file_deleted', 'file_detached', 'original_name', 'stored_name', 'stored_path'] as $marker) {
            $this->assertStringContainsString($marker, $service);
        }
    }
}
