<?php

namespace Tests\Feature;

use App\Services\Odin\OdinCatalog;
use Tests\TestCase;

class OdinFoundationTest extends TestCase
{
    public function test_private_api_requires_authentication_without_accept_header(): void
    {
        $this->get('/odin/api/v1/partidas')->assertUnauthorized()
            ->assertJsonPath('error.code', 'unauthenticated');
    }

    public function test_metadata_does_not_expose_storage_or_import_identifiers(): void
    {
        $row = (object) [
            'id' => 'ef8c81a1-2db0-4bdb-a92f-11985ed6df5c', 'odin_session_id' => 'sample',
            'operation_id' => 449, 'title' => 'Sample', 'world_id' => 'Tanoa',
            'world_size_m' => 15360, 'started_at' => '2026-12-05 20:00:00',
            'duration_seconds' => '2746.500', 'closed' => 1,
            'revision_id' => 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa',
        ];
        $meta = OdinCatalog::metadata($row);
        self::assertSame('2026-12-05T20:00:00Z', $meta['started_at']);
        self::assertSame(2746.5, $meta['duration_seconds']);
        self::assertSame('private', $meta['visibility']);
        self::assertSame('/odin/api/v1/partidas/'.$row->id.'/contenido', $meta['content_url']);
        self::assertArrayNotHasKey('revision_id', $meta);
    }

    public function test_revision_path_cannot_be_controlled_as_a_filesystem_path(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        OdinCatalog::revisionPath('../original.rpt');
    }

    public function test_odin_disk_is_private_and_not_served(): void
    {
        self::assertFalse(config('filesystems.disks.odin.serve'));
        self::assertSame(storage_path('app/odin-private'), config('filesystems.disks.odin.root'));
    }
}
