<?php

namespace Tests\Unit;

use App\Support\ChangelogBbcodeImport;
use InvalidArgumentException;
use Tests\TestCase;

class ChangelogBbcodeImportTest extends TestCase
{
    private function fixture(): string
    {
        return "[version]v1.0[/version]\n[change=frontend:new][b]Nueva función[/b][/change]\n[change=frontend:improvement][/change]\n[change=frontend:fix]Fix[/change]\n[change=filament:new][/change]\n[change=filament:improvement][/change]\n[change=filament:fix]ORBAT[/change]";
    }

    public function test_import_preserves_bbcode_and_system_changes_without_duplicates(): void
    {
        $parsed = ChangelogBbcodeImport::parse($this->fixture());
        $this->assertSame('v1.0', $parsed['version']);
        $this->assertCount(3, $parsed['changes']);
        $this->assertSame('[b]Nueva función[/b]', $parsed['changes'][0]['description']);
        $system = ['area' => 'system', 'type' => 'fix', 'description' => 'Sistema'];
        $first = ChangelogBbcodeImport::replace([$system], $parsed['changes']);
        $this->assertSame($first, ChangelogBbcodeImport::replace($first, $parsed['changes']));
        $this->assertContains($system, $first);
    }

    public function test_duplicate_or_incomplete_blocks_are_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChangelogBbcodeImport::parse($this->fixture().'[change=frontend:fix]duplicate[/change]');
    }

    public function test_missing_block_is_rejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        ChangelogBbcodeImport::parse(str_replace('[change=filament:new][/change]', '', $this->fixture()));
    }
}
