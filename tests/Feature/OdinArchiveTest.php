<?php
namespace Tests\Feature;

use App\Services\Odin\OdinArchive;
use App\Services\Odin\OdinLaunchPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Support\OdinPageFixture;
use Tests\TestCase;

final class OdinArchiveTest extends TestCase
{
    use OdinPageFixture;
    private const API='/odin/api/v1/archivo';
    private const TOKEN='archive-collector-test-token';
    private function install(): void
    {
        $this->installOdinPage();
        DB::statement('CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, platform_id INTEGER, deleted_at TEXT)');
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, deleted_at TEXT)');
        DB::statement("INSERT INTO platforms VALUES (1,'Arma 3')");
        DB::statement('INSERT INTO activities VALUES (1,1,NULL)');
        foreach(['2026_12_05_220000_create_odin_foundation','2026_12_07_160000_extend_odin_server_imports','2026_12_07_180000_add_odin_launch_policies','2026_12_08_190000_add_odin_recording_visibility','2026_12_13_120000_extend_odin_policy_lifecycle','2026_12_13_120100_create_odin_archive'] as $name){(require database_path('migrations/'.$name.'.php'))->up();}
        config(['odin.archive_enabled'=>true,'odin.archive_prune_enabled'=>false,'odin.archive_min_free_mib'=>256,'odin.archive_cutoff_utc'=>'2026-12-08T14:35:44.0388115Z','odin.launch_enabled'=>true,'odin.require_web_policy'=>true,'odin.server'=>'operativos','odin.import_token_hash'=>hash('sha256',self::TOKEN),'odin.queue_connection'=>'sync','odin.max_expanded_rpt_kib'=>1048576]);
        Storage::fake('odin');
    }
    private function headers(): array {return ['Accept'=>'application/json','Authorization'=>'Bearer '.self::TOKEN];}
    private function launch(bool $enabled=true): string
    {
        $id=(string)Str::uuid();DB::table('odin_launches')->insert(['id'=>$id,'server_id'=>'operativos','profile'=>'operativos','collector_profile'=>'operativos','mission'=>'test','world'=>'altis','activity_id'=>1,'actor_id'=>1,'enabled'=>$enabled,'activity_default'=>$enabled,'state'=>'claimed','requested_at'=>'2026-12-11 20:00:00','expires_at'=>'2026-12-11 21:00:00','claimed_at'=>'2026-12-11 20:05:00','ended_at'=>'2026-12-12 03:00:00']);return $id;
    }
    private function upload(string $launch,int $minute=0): array
    {
        $id='2026-12-11-21-'.$minute.'-0-500-1234-1';
        $plain="Mission name: Watchtower\nODIN START $id Altis 850 size=30720 launch_id=$launch\nODIN PLAYER $id [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\nODIN END $id 10 finished\n";
        $receipt=$this->post('/odin/api/v1/importaciones/servidor',['rpt'=>UploadedFile::fake()->createWithContent('watchtower.rpt.gz',gzencode($plain)),'odin_session_id'=>$id,'profile'=>'operativos','mission_name'=>'Watchtower'],$this->headers())->assertAccepted()->assertJsonPath('estado','lista')->json();
        return [$id,$receipt['id'],DB::table('odin_recordings')->where('odin_session_id',$id)->first()];
    }
    public function test_authenticated_inventory_recovers_missing_authorized_session_and_blocks_disabled_one(): void
    {
        $this->install();$launch=$this->launch();$scan=(string)Str::uuid();
        $data=['session_id'=>'2026-12-11-21-0-0-500-1234-1','launch_id'=>$launch,'title'=>'Watchtower','sha256'=>str_repeat('a',64),'bytes'=>20,'world'=>'altis','scan_id'=>$scan];
        $this->postJson(self::API.'/inventario',$data)->assertUnauthorized();
        $this->postJson(self::API.'/inventario',$data,$this->headers())->assertOk()->assertJsonPath('upload',true);
        $this->postJson(self::API.'/inventario',array_replace($data,['launch_id'=>$this->launch(false)]),$this->headers())->assertOk()->assertJsonPath('status','blocked')->assertJsonPath('upload',false);
        $this->postJson(self::API.'/inventario',$data,$this->headers())->assertOk()->assertJsonPath('upload',true);
        [$session,$import,$record]=$this->upload($launch);
        $this->postJson(self::API.'/inventario/'.$session.'/recibo',['sha256'=>$data['sha256'],'import_id'=>$import],$this->headers())->assertNoContent();
        $this->postJson(self::API.'/inventario',$data,$this->headers())->assertOk()->assertJsonPath('status','imported')->assertJsonPath('upload',false);
        self::assertSame(1,DB::table('odin_recordings')->count());
        $this->postJson(self::API.'/inventario',array_replace($data,['session_id'=>'2026-12-5-12-0-0-0-1-1']),$this->headers())->assertUnprocessable();
    }
    public function test_closed_session_reimports_global_only_enrichment_without_changing_original_samples(): void
    {
        $this->install();
        $launch = $this->launch();
        [$session, , $record] = $this->upload($launch);
        $oldRevision = $record->current_revision_id;
        $scan = (string) Str::uuid();
        $newHash = str_repeat('c', 64);
        $inventory = ['session_id' => $session, 'launch_id' => $launch,
            'title' => 'Watchtower', 'sha256' => $newHash, 'bytes' => 180,
            'world' => 'altis', 'scan_id' => $scan];

        // Regression: a closed revision must not mark a changed, unreceived archive imported.
        $this->postJson(self::API.'/inventario', $inventory, $this->headers())
            ->assertOk()->assertJsonPath('status', 'pending')->assertJsonPath('upload', true);
        // Regression: an old inventory row marked imported without any receipt must recover.
        DB::table('odin_archive_inventory')->where('session_id', $session)
            ->update(['status' => 'imported', 'import_id' => null]);
        $this->postJson(self::API.'/inventario', $inventory, $this->headers())
            ->assertOk()->assertJsonPath('upload', true);

        $plain = "Mission name: Watchtower\nODIN START $session Altis 850 size=30720 launch_id=$launch\n"
            . "ODIN GLOBAL $session [1,[[3,4,5]]]\n"
            . "ODIN PLAYER $session [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n"
            . "ODIN END $session 10 finished\n";
        $receipt = $this->post('/odin/api/v1/importaciones/servidor', [
            'rpt' => UploadedFile::fake()->createWithContent('watchtower.rpt.gz', gzencode($plain)),
            'odin_session_id' => $session, 'profile' => 'operativos',
            'mission_name' => 'Watchtower',
        ], $this->headers())->assertAccepted()->assertJsonPath('estado', 'lista')->json();
        $this->postJson(self::API.'/inventario/'.$session.'/recibo',
            ['sha256' => $newHash, 'import_id' => $receipt['id']], $this->headers())->assertNoContent();
        $this->postJson(self::API.'/inventario', $inventory, $this->headers())
            ->assertOk()->assertJsonPath('status', 'imported')->assertJsonPath('upload', false);
        self::assertSame(1, DB::table('odin_recordings')->count());
        $revisions = DB::table('odin_revisions')->where('recording_id', $record->id)->get();
        self::assertCount(2, $revisions);
        $current = DB::table('odin_recordings')->where('id', $record->id)->value('current_revision_id');
        self::assertNotSame($oldRevision, $current);
        self::assertSame('ready', DB::table('odin_revisions')->where('id', $current)->value('status'));
        $content = Storage::disk('odin')->get('revisions/'.$current.'.rpt');
        self::assertStringContainsString('ODIN GLOBAL', gzdecode($content) ?: $content);
    }

    public function test_global_enrichment_rejects_changes_to_existing_contact_or_player(): void
    {
        $directory = sys_get_temp_dir().'/odin-043-'.Str::uuid();
        mkdir($directory);
        $old = $directory.'/old.rpt';
        file_put_contents($old, "\"ODIN START 1 altis\"\n\"ODIN PLAYER 1 old\"\n\"ODIN END 1 done\"\n");
        try {
            $safe = new \App\Services\Odin\OdinSessionBuffer($directory);
            $safe->append("\"ODIN START 1 altis\"\n");
            $safe->append("\"ODIN GLOBAL 1 [0,[]]\"\n");
            $safe->append("\"ODIN PLAYER 1 old\"\n");
            $safe->append("\"ODIN END 1 done\"\n");
            self::assertTrue($safe->isGlobalOnlyEnrichment($old));
            unset($safe);
            $unsafe = new \App\Services\Odin\OdinSessionBuffer($directory);
            $unsafe->append("\"ODIN START 1 altis\"\n");
            $unsafe->append("\"ODIN GLOBAL 1 [0,[]]\"\n");
            $unsafe->append("\"ODIN PLAYER 1 changed\"\n");
            $unsafe->append("\"ODIN END 1 done\"\n");
            self::assertFalse($unsafe->isGlobalOnlyEnrichment($old));
            unset($unsafe);
        } finally {
            @unlink($old);
            @rmdir($directory);
        }
    }

    public function test_cache_retains_recent_and_unverified_then_restores_exact_older_revision_with_same_uuid(): void
    {
        $this->install();$launch=$this->launch();[,,$old]=$this->upload($launch,0);[,,$recent]=$this->upload($launch,1);
        $archive=app(OdinArchive::class);self::assertSame(4,$archive->discover());
        OdinArchive::settings();DB::table('odin_archive_settings')->update(['keep_recent'=>1]);
        $oldObject=DB::table('odin_archive_objects')->where('kind','revision')->where('source_id',$old->current_revision_id)->first();
        $recentObject=DB::table('odin_archive_objects')->where('kind','revision')->where('source_id',$recent->current_revision_id)->first();
        $path=OdinArchive::relative($oldObject);$stored=Storage::disk('odin')->get($path);
        $this->get(self::API.'/objetos/'.$oldObject->id)->assertUnauthorized();
        $this->postJson(self::API.'/objetos/'.$oldObject->id.'/confirmar',['sha256'=>str_repeat('0',64),'bytes'=>$oldObject->bytes],$this->headers())->assertUnprocessable();
        $this->postJson(self::API.'/objetos/'.$oldObject->id.'/confirmar',['sha256'=>$oldObject->sha256,'bytes'=>$oldObject->bytes],$this->headers())->assertNoContent();
        $this->postJson(self::API.'/objetos/'.$recentObject->id.'/confirmar',['sha256'=>$recentObject->sha256,'bytes'=>$recentObject->bytes],$this->headers())->assertNoContent();
        DB::table('odin_archive_objects')->update(['created_at'=>now()->subDays(2)]);
        self::assertCount(1,$archive->prune(true));Storage::disk('odin')->assertExists($path); // feature switch is off
        config(['odin.archive_prune_enabled'=>true]);self::assertCount(1,$archive->prune(true));Storage::disk('odin')->assertMissing($path);
        Storage::disk('odin')->assertExists(OdinArchive::relative($recentObject));
        $url='/odin/api/v1/partidas/'.$old->id.'/contenido';
        $this->getJson('/odin/api/v1/partidas')->assertOk()->assertJsonCount(2,'data');
        $this->getJson($url)->assertAccepted();$this->getJson($url)->assertAccepted();
        self::assertSame(1,DB::table('odin_archive_objects')->whereNotNull('requested_at')->count());
        $restore=self::API.'/objetos/'.$oldObject->id.'/recuperar';
        $this->post($restore,['file'=>UploadedFile::fake()->createWithContent('bad.bin','bad')],$this->headers())->assertUnprocessable();
        Storage::disk('odin')->assertMissing($path);
        $this->post($restore,['file'=>UploadedFile::fake()->createWithContent('copy.bin',$stored)],$this->headers())->assertNoContent();
        $response=$this->get($url)->assertOk();self::assertStringContainsString('ODIN PLAYER',$response->streamedContent());
        self::assertSame($old->current_revision_id,DB::table('odin_recordings')->where('id',$old->id)->value('current_revision_id'));
        self::assertCount(0,$archive->prune(true));
        DB::table('odin_recordings')->where('id',$old->id)->update(['policy_blocked'=>true]);$this->get($url)->assertNotFound();
    }
    public function test_hidden_recording_does_not_consume_recent_slots_and_is_evicted_after_verified_backup(): void
    {
        $this->install();
        $launch = $this->launch();
        [, , $old] = $this->upload($launch, 0);
        [, , $hidden] = $this->upload($launch, 1);
        [, , $new] = $this->upload($launch, 2);
        $archive = app(OdinArchive::class);
        self::assertSame(6, $archive->discover());
        // Ensure the server-specific settings row exists before updating it.
        OdinArchive::settings();
        DB::table('odin_archive_settings')->update(['keep_recent' => 2]);
        self::assertSame([$new->id, $hidden->id], $archive->recent());

        $object = DB::table('odin_archive_objects')->where('kind', 'revision')
            ->where('source_id', $hidden->current_revision_id)->first();
        $path = OdinArchive::relative($object);
        Storage::disk('odin')->assertExists($path);
        DB::table('odin_recordings')->where('id', $hidden->id)->update(['is_hidden' => true]);

        // Hiding the middle recording promotes the older visible recording.
        self::assertSame([$new->id, $old->id], $archive->recent());
        self::assertFalse($archive->canRestore($object));
        self::assertSame([], $archive->pruneHidden(true, $hidden->id));
        Storage::disk('odin')->assertExists($path); // No verified backup: never destroy data.

        $this->postJson(self::API.'/objetos/'.$object->id.'/confirmar',
            ['sha256' => $object->sha256, 'bytes' => $object->bytes], $this->headers())->assertNoContent();
        config(['odin.archive_prune_enabled' => true]);
        $removed = $archive->pruneHidden(true, $hidden->id);
        self::assertCount(1, $removed);
        self::assertSame($object->id, $removed[0]['id']);
        Storage::disk('odin')->assertMissing($path);
        self::assertNotNull(DB::table('odin_archive_objects')->where('id', $object->id)->value('evicted_at'));
        self::assertFalse($archive->request(DB::table('odin_archive_objects')->where('id', $object->id)->first()));
        self::assertSame([], $archive->pruneHidden(true, $hidden->id));
    }

    public function test_strict_upload_refuses_untagged_or_explicitly_disabled_before_persisting(): void
    {
        $this->install();$id='2026-12-11-21-0-0-500-1234-1';
        foreach(['',' launch_id='.$this->launch(false)] as $tag){
            $plain="ODIN START $id Altis 850$tag\nODIN PLAYER $id [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n";
            $this->post('/odin/api/v1/importaciones/servidor',['rpt'=>UploadedFile::fake()->createWithContent('test.rpt.gz',gzencode($plain)),'odin_session_id'=>$id,'profile'=>'operativos'],$this->headers())->assertUnprocessable();
        }
        self::assertSame(0,DB::table('odin_imports')->count());self::assertSame([],Storage::disk('odin')->allFiles('imports'));
    }
}
