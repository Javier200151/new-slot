<?php

namespace Tests\Feature;

use App\Models\GameMap;
use App\Services\Odin\OdinArchive;
use App\Services\Odin\OdinMapImport;
use App\Services\Odin\OdinRemoteMaps;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\OdinPageFixture;
use Tests\TestCase;

final class OdinRemoteMapsTest extends TestCase
{
    use OdinPageFixture;
    private const API='/odin/api/v1/archivo/mapas';
    private const TOKEN='odin-map-collector-test-token';
    private function install(): void
    {
        $this->installOdinPage();
        DB::statement('CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement("INSERT INTO platforms VALUES (1,'Arma 3')");
        DB::statement('CREATE TABLE maps (id INTEGER PRIMARY KEY, name TEXT, platform_id INTEGER, created_at TEXT, updated_at TEXT)');
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY)');
        foreach(['2026_12_05_220000_create_odin_foundation','2026_12_07_160000_extend_odin_server_imports','2026_12_07_160100_add_odin_cartography_to_maps','2026_12_07_180000_add_odin_launch_policies','2026_12_08_190000_add_odin_recording_visibility','2026_12_13_120000_extend_odin_policy_lifecycle','2026_12_13_120100_create_odin_archive','2026_12_13_180000_create_odin_map_archive'] as $name){(require database_path('migrations/'.$name.'.php'))->up();}
        Storage::fake('odin');
        config(['odin.archive_enabled'=>true,'odin.launch_enabled'=>true,'odin.require_web_policy'=>true,'odin.map_archive_enabled'=>true,'odin.map_archive_prune_enabled'=>false,'odin.server'=>'operativos','odin.archive_min_free_mib'=>256,'odin.import_token_hash'=>hash('sha256',self::TOKEN),'odin.map_staging_directory'=>storage_path('framework/testing/odin-map-no-staging')]);
        OdinArchive::settings();
    }
    private function headers(): array {return ['Accept'=>'application/json','Authorization'=>'Bearer '.self::TOKEN];}
    private function webp(): string {return base64_decode('UklGRh4AAABXRUJQVlA4TBEAAAAvAUAAAAdQj1IUpf+BiOh/AAA=');}
    private function definition(int $width=8192): array {return ['bounds'=>['x'=>0,'y'=>0,'width'=>$width,'height'=>$width],'credit'=>'Original'];}
    private function terrain(string $world='fow_map_henderson',?string $bytes=null): array
    {
        $bytes??=$this->webp();$definition=$this->definition();$meta=json_encode($definition);$hash=hash('sha256',$bytes);
        return ['world'=>$world,'definition'=>$definition,'source_files'=>['metadata'=>['sha256'=>hash('sha256',$meta),'bytes'=>strlen($meta)],'script'=>['sha256'=>hash('sha256','not executable'),'bytes'=>strlen('not executable')]],'fresh'=>true,
            'layers'=>array_map(fn($type)=>['type'=>$type,'sha256'=>$hash,'bytes'=>strlen($bytes),'fresh'=>true],['orografia','satellite','relieve'])];
    }
    private function inventory(array $items,bool $complete=true): void
    {
        $this->postJson(self::API.'/inventario',['complete'=>$complete,'items'=>$items],$this->headers())->assertOk()->assertJsonPath('terrains',count($items));
    }
    private function row(string $world,string $type='satellite'): object
    {
        return DB::table('odin_map_archive_layers')->where('world',$world)->where('type',$type)->where('active',true)->first();
    }
    private function restore(object $row,?string $bytes=null): void
    {
        $this->post(self::API.'/'.$row->id.'/recuperar',['file'=>UploadedFile::fake()->createWithContent('original.webp',$bytes??$this->webp())],$this->headers())->assertNoContent();
    }
    private function recentRecording(string $world,string $startedAt): string
    {
        $record=(string)Str::uuid();$import=(string)Str::uuid();$revision=(string)Str::uuid();
        DB::table('odin_imports')->insert(['id'=>$import,'server_id'=>'operativos','sha256'=>hash('sha256',$import),'status'=>'lista','uploaded_by'=>null]);
        DB::table('odin_recordings')->insert(['id'=>$record,'server_id'=>'operativos','odin_session_id'=>$record,'uploaded_by'=>null,'current_revision_id'=>null,'policy_blocked'=>false,'is_hidden'=>false]);
        DB::table('odin_revisions')->insert(['id'=>$revision,'recording_id'=>$record,'import_id'=>$import,'sha256'=>hash('sha256',$revision),'title'=>$world,'world_id'=>$world,'started_at'=>$startedAt,'duration_seconds'=>5,'closed'=>true,'player_samples'=>1,'status'=>'ready']);
        DB::table('odin_recordings')->where('id',$record)->update(['current_revision_id'=>$revision]);
        return $record;
    }
    public function test_remote_world_is_available_without_map_association_and_single_texture_is_restored_on_demand(): void
    {
        $this->install();$terrain=$this->terrain();
        $this->postJson(self::API.'/inventario',['complete'=>true,'items'=>[$terrain]])->assertUnauthorized();
        $this->inventory([$terrain]);
        $this->getJson('/odin/mapa/fow_map_henderson/manifest.json')->assertOk()->assertJsonPath('bounds.width',8192)->assertJsonCount(3,'layers');
        self::assertSame([],Storage::disk('odin')->allFiles());
        $url='/odin/mapa/fow_map_henderson/capas/satellite';
        $this->getJson($url)->assertAccepted()->assertJsonPath('estado','cargando');
        $this->getJson($url)->assertAccepted();
        self::assertSame(1,DB::table('odin_map_archive_layers')->whereNotNull('requested_at')->count());
        $row=$this->row('fow_map_henderson');
        $this->post(self::API.'/'.$row->id.'/recuperar',['file'=>UploadedFile::fake()->createWithContent('bad.webp','bad')],$this->headers())->assertUnprocessable();
        $this->restore($row);
        $response=$this->get($url)->assertOk()->assertHeader('Content-Type','image/webp');
        self::assertSame($this->webp(),$response->streamedContent());
        self::assertSame([$row->world],DB::table('odin_map_archive_layers')->whereNotNull('cached_at')->pluck('world')->all());
        $this->get('/odin/mapa/fow_map_henderson/capas.js')->assertNotFound();
        DB::table('pages')->where('slug','odin')->update(['visible_to'=>json_encode(['ACTIVO'])]);
        $this->getJson($url)->assertNotFound();
    }
    public function test_recent_terrain_is_shared_across_recordings_and_history_expires_only_when_verified(): void
    {
        $this->install();
        DB::table('odin_archive_settings')->update(['keep_recent'=>2]);
        $this->recentRecording('fow_map_henderson','2026-12-10 20:00:00');
        $this->recentRecording('TAKISTAN','2026-12-11 20:00:00');
        $this->recentRecording('takistan','2026-12-12 20:00:00');
        $this->inventory([$this->terrain(),$this->terrain('takistan')]);
        $maps=app(OdinRemoteMaps::class);self::assertSame(['takistan'],$maps->recentWorlds());
        self::assertSame(3,DB::table('odin_map_archive_layers')->where('world','takistan')->whereNotNull('requested_at')->count());
        $this->restore($this->row('takistan'));
        $old=$this->row('fow_map_henderson');$this->getJson('/odin/mapa/fow_map_henderson/capas/satellite')->assertAccepted();$this->restore($old);
        DB::table('odin_map_archive_layers')->whereNotNull('cached_at')->update(['cached_at'=>now()->subDays(2),'last_access_at'=>now()->subDays(2)]);
        self::assertCount(1,$maps->prune(true));Storage::disk('odin')->assertExists(OdinRemoteMaps::relative($old));
        config(['odin.map_archive_prune_enabled'=>true]);
        DB::table('odin_map_archive_layers')->where('id',$old->id)->update(['seen_at'=>now()->subDay()]);
        self::assertSame([],$maps->prune(true));
        DB::table('odin_map_archive_layers')->where('id',$old->id)->update(['seen_at'=>now()]);
        self::assertCount(1,$maps->prune(true));Storage::disk('odin')->assertMissing(OdinRemoteMaps::relative($old));
        Storage::disk('odin')->assertExists(OdinRemoteMaps::relative($this->row('takistan')));
        $this->getJson('/odin/mapa/fow_map_henderson/manifest.json')->assertOk()->assertJsonCount(3,'layers');
        $this->getJson('/odin/mapa/fow_map_henderson/capas/satellite')->assertAccepted();$this->restore($old);
        Storage::disk('odin')->assertExists(OdinRemoteMaps::relative($old));
    }
    public function test_partial_inventory_preserves_missing_worlds_and_versions_are_not_overwritten(): void
    {
        $this->install();$this->inventory([$this->terrain(),$this->terrain('takistan')]);
        $row=$this->row('fow_map_henderson');
        $this->getJson('/odin/mapa/fow_map_henderson/capas/satellite')->assertAccepted();$this->restore($row);
        $next=$this->terrain('fow_map_henderson',$this->webp().'different-original');
        $this->inventory([$next],false);
        $this->getJson('/odin/mapa/takistan/manifest.json')->assertOk();
        $this->getJson('/odin/mapa/fow_map_henderson/capas/satellite?v='.$row->sha256)->assertStatus(409);
        Storage::disk('odin')->assertExists(OdinRemoteMaps::relative($row));
        self::assertNotSame($row->id,$this->row('fow_map_henderson')->id);
        $this->inventory([$next],true);$this->getJson('/odin/mapa/takistan/manifest.json')->assertNotFound();
        self::assertCount(0,app(OdinRemoteMaps::class)->prune(true));
    }
    public function test_manual_cartography_precedence_and_legacy_cleanup_requires_identical_windows_bytes(): void
    {
        $this->install();$terrain=$this->terrain();$this->inventory([$terrain]);
        $metadata='maps/cartography/uploads/'.Str::uuid().'.json';
        $custom='maps/cartography/uploads/'.Str::uuid().'.webp';
        $legacy='maps/cartography/imports/1/'.Str::uuid().'.webp';
        Storage::disk('odin')->put($metadata,json_encode($this->definition()));Storage::disk('odin')->put($custom,$this->webp());Storage::disk('odin')->put($legacy,$this->webp());
        DB::table('maps')->insert(['id'=>1,'name'=>'Henderson','platform_id'=>1,'odin_world_id'=>'fow_map_henderson','odin_metadata_path'=>$metadata,'odin_satellite_path'=>$custom,'odin_relief_path'=>$legacy]);
        $this->getJson('/odin/mapa/fow_map_henderson/manifest.json')->assertOk()->assertJsonCount(3,'layers')->assertJsonPath('layers.1.url','/odin/mapa/fow_map_henderson/capas/satellite');
        $maps=app(OdinRemoteMaps::class);self::assertCount(1,$maps->retireLegacy(true));Storage::disk('odin')->assertExists($legacy);
        config(['odin.map_archive_prune_enabled'=>true]);
        Storage::disk('odin')->put($legacy,'different');self::assertSame([],$maps->retireLegacy(true));
        Storage::disk('odin')->put($legacy,$this->webp());self::assertCount(1,$maps->retireLegacy(true));
        Storage::disk('odin')->assertMissing($legacy);Storage::disk('odin')->assertExists($custom);Storage::disk('odin')->assertExists($metadata);
        self::assertNull(DB::table('maps')->where('id',1)->value('odin_relief_path'));
        $this->getJson('/odin/mapa/fow_map_henderson/capas/relieve')->assertAccepted();
    }
    public function test_available_remote_terrain_can_be_associated_without_copying_any_file(): void
    {
        $this->install();$this->inventory([$this->terrain()]);
        DB::table('maps')->insert(['id'=>1,'name'=>'Henderson Field','platform_id'=>1]);
        $import=app(OdinMapImport::class);self::assertArrayHasKey('fow_map_henderson',$import->available());
        $import->associate(GameMap::findOrFail(1),'fow_map_henderson');
        self::assertSame('fow_map_henderson',GameMap::findOrFail(1)->odin_world_id);
        self::assertArrayNotHasKey('fow_map_henderson',$import->available());
        self::assertSame([],Storage::disk('odin')->allFiles());
    }
    public function test_inventory_rejects_traversal_invalid_bounds_duplicate_layers_and_empty_full_scan(): void
    {
        $this->install();$original=$this->terrain();
        $invalid=$original;$invalid['world']='../private';
        $duplicate=$original;$duplicate['layers'][]=$duplicate['layers'][0];
        $badBounds=$original;$badBounds['definition']['bounds']['width']=0;
        foreach([[$invalid],[$duplicate],[$badBounds],[]] as $items){
            $this->postJson(self::API.'/inventario',['complete'=>true,'items'=>$items],$this->headers())->assertUnprocessable();
        }
        self::assertSame(0,DB::table('odin_map_archive_terrains')->count());
    }
}
