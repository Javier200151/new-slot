<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class OdinPublicationTest extends TestCase
{
    use \Tests\Support\OdinPageFixture;
    public function test_publication_disabled_by_default(): void
    {
        $this->installOdinPage();
        config(['odin.publication_enabled' => false]);
        $this->get('/odin/p/'.str_repeat('a', 64).'/contenido')->assertNotFound();
    }

    public function test_public_content_only_returns_reviewed_copy_and_checks_revocation_and_expiry(): void
    {
        $previous = config('database.default');
        config(['database.connections.odin_public_test' => [
            'driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true,
        ], 'odin.enabled' => true, 'odin.publication_enabled' => true]);
        DB::setDefaultConnection('odin_public_test');
        Storage::fake('odin');
        try {
            $this->installOdinPage();
            DB::statement('CREATE TABLE odin_publications (id TEXT PRIMARY KEY, title TEXT)');
            DB::statement('CREATE TABLE odin_links (id TEXT PRIMARY KEY, publication_id TEXT, token_hash TEXT, expires_at TEXT, revoked_at TEXT)');
            $id = 'aaaaaaaa-aaaa-4aaa-aaaa-aaaaaaaaaaaa';
            $token = str_repeat('b', 64);
            DB::table('odin_publications')->insert(['id' => $id, 'title' => 'Approved']);
            DB::table('odin_links')->insert(['id' => 'link', 'publication_id' => $id, 'token_hash' => hash('sha256', $token)]);
            Storage::disk('odin')->put('publications/'.$id.'.rpt', 'reviewed copy');
            Storage::disk('odin')->put('revisions/'.$id.'.rpt', 'private original');
            $url = '/odin/p/'.$token.'/contenido';
            $response = $this->get($url)->assertOk()->assertHeader('Referrer-Policy', 'no-referrer');
            self::assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
            self::assertSame('reviewed copy', $response->streamedContent());
            DB::table('pages')->where('slug', 'odin')->update(['visible_to' => json_encode(['ACTIVO'])]);
            $this->get($url)->assertNotFound();
            DB::table('pages')->where('slug', 'odin')->update(['visible_to' => null]);
            DB::table('odin_links')->update(['revoked_at' => now()]);
            $this->get($url)->assertNotFound();
            DB::table('odin_links')->update(['revoked_at' => null, 'expires_at' => now()->utc()->subMinute()]);
            $this->get($url)->assertNotFound();
            $this->get('/odin/p/'.str_repeat('c', 64).'/contenido')->assertNotFound();
        } finally {
            DB::setDefaultConnection($previous);
            DB::purge('odin_public_test');
        }
    }
}
