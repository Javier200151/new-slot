<?php
namespace Tests\Feature;

use App\Services\Odin\OdinLaunchPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OdinStrictPolicyTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, deleted_at TEXT)');
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, deleted_at TEXT)');
        foreach (['2026_12_05_220000_create_odin_foundation','2026_12_07_160000_extend_odin_server_imports','2026_12_07_180000_add_odin_launch_policies','2026_12_13_120000_extend_odin_policy_lifecycle'] as $name) { (require database_path('migrations/'.$name.'.php'))->up(); }
        config(['odin.enabled'=>true,'odin.launch_enabled'=>true,'odin.require_web_policy'=>true,'odin.server'=>'operativos','odin.launch_profiles'=>['operativos'=>'operativos'],'odin.launch_mission_control_profile'=>'operativos','odin.launch_token_hash'=>hash('sha256','test'),'odin.launch_window_seconds'=>3600]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-13T10:00:00Z'));
    }
    protected function tearDown(): void { CarbonImmutable::setTestNow(); parent::tearDown(); }
    private function reserve(bool $enabled): string {
        return (new OdinLaunchPolicy)->reserve(['server_id'=>'operativos','profile'=>'operativos','collector_profile'=>'operativos','mission'=>'test','world'=>'altis','activity_id'=>1,'actor_id'=>1,'enabled'=>$enabled,'activity_default'=>$enabled]);
    }
    private function resolve(string $mission='test'): array {
        return (new OdinLaunchPolicy)->resolve(['instance_id'=>(string)Str::uuid(),'server_id'=>'operativos','profile'=>'operativos','mission_name'=>$mission,'world_name'=>'altis','observed_at'=>CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z')]);
    }
    public function test_restarts_keep_skip_beyond_initial_window_and_stop_closes_it(): void {
        $id=$this->reserve(false); self::assertSame($id,$this->resolve()[1]['launch_id']);
        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addHours(4));
        self::assertFalse($this->resolve()[1]['enabled']); self::assertSame($id,$this->resolve()[1]['launch_id']);
        self::assertSame(409,$this->resolve('other')[0]);
        (new OdinLaunchPolicy)->stop(); self::assertSame(409,$this->resolve()[0]);
    }
    public function test_new_request_replaces_previous_only_after_claim_and_historical_permission_survives(): void {
        $id=$this->reserve(true); $this->resolve();
        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addSecond());
        $new=$this->reserve(false); self::assertSame($new,$this->resolve()[1]['launch_id']);
        self::assertNotNull(DB::table('odin_launches')->where('id',$id)->value('ended_at'));
        $launch=(new OdinLaunchPolicy)->importLaunch((object)['server_id'=>'operativos','source_profile'=>'operativos'],['id'=>'2026-12-13-10-0-0-0-1-1','launch_id'=>$id,'world_id'=>'altis']);
        self::assertSame($id,$launch->id);
    }
    public function test_automatic_unmanaged_import_fails_closed(): void {
        self::assertSame(409,$this->resolve()[0]);
        $this->expectException(\InvalidArgumentException::class);
        (new OdinLaunchPolicy)->importLaunch((object)['server_id'=>'operativos','source_profile'=>'operativos'],['launch_id'=>null]);
    }
}
