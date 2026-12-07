<?php

namespace Tests\Feature;

use App\Services\Odin\OdinMapAssets;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\OdinPageFixture;
use Tests\TestCase;

final class OdinMapAssetsTest extends TestCase
{
    use OdinPageFixture;

    private function installMaps(): void
    {
        $this->installOdinPage();
        DB::statement('CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement("INSERT INTO platforms VALUES (1,'Arma 3'), (2,'Arma Reforger')");
        DB::statement('CREATE TABLE maps (id INTEGER PRIMARY KEY, name TEXT, platform_id INTEGER, created_at TEXT, updated_at TEXT)');
        (require database_path('migrations/2026_12_07_160100_add_odin_cartography_to_maps.php'))->up();
        Storage::fake('odin');
    }

    private function fixture(): string
    {
        $root = sys_get_temp_dir().'/odin-maps-'.Str::uuid();
        $world = $root.'/chernarus_2035';
        mkdir($world, 0700, true);
        file_put_contents($world.'/mapa.json', json_encode(['bounds' => ['x' => 0, 'y' => 0, 'width' => 20480, 'height' => 20480], 'credit' => 'Chernarus 2035 · Cartografía para ODIN']));
        foreach (['orografia.webp', 'satelite.webp', 'relieve.webp'] as $name) {
            file_put_contents($world.'/'.$name, base64_decode('UklGRh4AAABXRUJQVlA4TBEAAAAvAUAAAAdQj1IUpf+BiOh/AAA='));
        }
        file_put_contents($world.'/capas.js', 'this must never be copied or executed');
        return $root;
    }

    public function test_import_maps_dry_run_then_associates_the_original_layers_to_the_existing_arma3_map(): void
    {
        $this->installMaps();
        DB::table('maps')->insert([['id' => 1, 'name' => 'Chernarus 2035', 'platform_id' => 1], ['id' => 2, 'name' => 'Chernarus 2035', 'platform_id' => 2]]);
        $root = $this->fixture();
        try {
            $this->artisan('odin:mapas', ['directorio' => $root])->assertSuccessful();
            self::assertNull(DB::table('maps')->where('id', 1)->value('odin_world_id'));
            self::assertSame([], Storage::disk('odin')->allFiles());
            $this->artisan('odin:mapas', ['directorio' => $root, '--apply' => true])->assertSuccessful();
            $map = DB::table('maps')->where('id', 1)->first();
            self::assertSame('chernarus_2035', $map->odin_world_id);
            self::assertNull(DB::table('maps')->where('id', 2)->value('odin_world_id'));
            self::assertCount(4, Storage::disk('odin')->allFiles());
            self::assertTrue(Storage::disk('odin')->exists($map->odin_satellite_path));
            $this->getJson('/odin/mapa/chernarus_2035/manifest.json')->assertOk()
                ->assertJsonPath('bounds.width', 20480)->assertJsonCount(3, 'layers')
                ->assertJsonPath('layers.1.url', '/odin/mapa/chernarus_2035/capas/satellite');
            $this->get('/odin/mapa/chernarus_2035/capas/satellite')->assertOk()->assertHeader('Content-Type', 'image/webp');
            $this->get('/odin/mapa/chernarus_2035/capas.js')->assertNotFound();
            $this->get('/odin/mapa/chernarus_2035/capas/unknown')->assertNotFound();
            $this->artisan('odin:mapas', ['directorio' => $root, '--apply' => true])->assertSuccessful();
            self::assertCount(4, Storage::disk('odin')->allFiles());
            self::assertSame($map->odin_satellite_path, DB::table('maps')->where('id', 1)->value('odin_satellite_path'));
            DB::table('pages')->where('slug', 'odin')->update(['visible_to' => json_encode(['ACTIVO'])]);
            $this->getJson('/odin/mapa/chernarus_2035/manifest.json')->assertNotFound();
            $this->get('/odin/mapa/chernarus_2035/capas/satellite')->assertNotFound();
        } finally { File::deleteDirectory($root); }
    }

    public function test_ambiguous_names_and_existing_different_layers_are_never_overwritten(): void
    {
        $this->installMaps();
        DB::table('maps')->insert([['id' => 1, 'name' => 'Chernarus 2035', 'platform_id' => 1], ['id' => 2, 'name' => 'Chernarus_2035', 'platform_id' => 1]]);
        $root = $this->fixture();
        try {
            $this->artisan('odin:mapas', ['directorio' => $root, '--apply' => true])->assertFailed();
            self::assertSame([], Storage::disk('odin')->allFiles());
            $this->artisan('odin:mapas', ['directorio' => $root, '--apply' => true, '--map' => ['chernarus_2035:1']])->assertSuccessful();
            $path = DB::table('maps')->where('id', 1)->value('odin_metadata_path');
            Storage::disk('odin')->put($path, '{"different":true}');
            $this->artisan('odin:mapas', ['directorio' => $root, '--apply' => true])->assertFailed();
            self::assertSame('{"different":true}', Storage::disk('odin')->get($path));
            self::assertFalse(OdinMapAssets::storedPath('imports/secret.rpt', 'webp'));
            self::assertFalse(OdinMapAssets::storedPath('maps/cartography/../secret.webp', 'webp'));
        } finally { File::deleteDirectory($root); }
    }
}
