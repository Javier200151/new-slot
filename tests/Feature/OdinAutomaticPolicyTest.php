<?php

namespace Tests\Feature;

use App\Services\MemberProcedures\TelegramService;
use App\Services\MissionControl\MissionControlClient;
use App\Services\MissionControl\MissionControlTelegramMonitor;
use App\Services\Odin\OdinLaunchPolicy;
use App\Services\Odin\OdinLiveMonitor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OdinAutomaticPolicyTest extends TestCase
{
    private string $cert;
    private array $server;
    private string $mode = 'windows';
    private string $tail = '';

    protected function setUp(): void
    {
        parent::setUp();
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, activity_type_id INTEGER, platform_id INTEGER, campaign_id INTEGER NULL, pbo_path TEXT, name TEXT, deleted_at TEXT NULL)');
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, event_status_id INTEGER, name TEXT, date TEXT, duration INTEGER, deleted_at TEXT NULL)');
        DB::statement('CREATE TABLE event_status (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE activity_types (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE platforms (id INTEGER PRIMARY KEY, name TEXT)');
        DB::statement('CREATE TABLE campaign (id INTEGER PRIMARY KEY, persistent INTEGER)');
        DB::table('event_status')->insert(['id'=>1,'name'=>'ACTIVO']);
        DB::table('activity_types')->insert(['id'=>1,'name'=>'OPERACIÓN']);
        DB::table('platforms')->insert(['id'=>1,'name'=>'Arma 3']);
        foreach (['2026_12_05_220000_create_odin_foundation','2026_12_07_160000_extend_odin_server_imports','2026_12_07_180000_add_odin_launch_policies','2026_12_13_120000_extend_odin_policy_lifecycle','2026_12_15_220000_extend_odin_automatic_policy'] as $name) { (require database_path('migrations/'.$name.'.php'))->up(); }
        DB::table('activities')->insert(['id'=>10,'activity_type_id'=>1,'platform_id'=>1,'name'=>'Test','pbo_path'=>'activity-pbos/11111111-1111-1111-1111-111111111111/Test.Altis.pbo','odin_enabled'=>true]);
        DB::table('events')->insert(['id'=>20,'activity_id'=>10,'event_status_id'=>1,'name'=>'Operativo Test','date'=>'2026-12-15 19:45:00','duration'=>180]);
        DB::statement('CREATE TABLE mission_control_telegram_deliveries (id INTEGER PRIMARY KEY AUTOINCREMENT, chat_id TEXT, message_key TEXT, event_id INTEGER NULL, result TEXT, sent_at TEXT, created_at TEXT, updated_at TEXT, UNIQUE(chat_id,message_key))');
        $this->cert = tempnam(sys_get_temp_dir(), 'sqa-odin-ca-');
        file_put_contents($this->cert, 'test only');
        config(['odin.enabled'=>true,'odin.launch_enabled'=>true,'odin.require_web_policy'=>true,'odin.automatic_policy_enabled'=>true,
            'odin.server'=>'operativos','odin.launch_profiles'=>['operativos'=>'operativos'],'odin.launch_mission_control_profile'=>'operativos',
            'odin.launch_token_hash'=>hash('sha256','test-launch'),'odin.import_token_hash'=>hash('sha256','test-import'),
            'odin.launch_window_seconds'=>3600,'odin.monitor_log_source'=>'server',
            'mission_control.enabled'=>true,'mission_control.url'=>'https://192.168.37.1:8443/api/v1',
            'mission_control.secret'=>str_repeat('s',40),'mission_control.ca_certificate'=>$this->cert]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15T18:46:00Z'));
        $this->server = ['id'=>'operativos','estado'=>'en_marcha','desde'=>'2026-12-15T19:45:25+01:00',
            'mision'=>['evento'=>['id'=>20],'actividad'=>['id'=>10],'pbo'=>'Test.Altis.pbo'],'jugadores'=>['actuales'=>10]];
        Http::fake(function ($request) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            $data = match ($path) {
                '/api/v1/salud' => ['modo'=>$this->mode],
                '/api/v1/servidores' => [$this->server],
                '/api/v1/servidores/operativos/logs' => ['fuentes'=>[['id'=>'server','archivos'=>[['nombre'=>'arma3server_x64_2026-12-15_19-45-25.rpt']]]]],
                '/api/v1/servidores/operativos/logs/server/arma3server_x64_2026-12-15_19-45-25.rpt' => ['texto'=>$this->tail,'fin'=>strlen($this->tail),'mas'=>false,'reiniciado'=>false],
                default => throw new \RuntimeException('Unexpected request: '.$path),
            };
            return Http::response(['data'=>$data], 200);
        });
    }
    protected function tearDown(): void { CarbonImmutable::setTestNow(); @unlink($this->cert); parent::tearDown(); }
    private function query(array $extra = []): array
    {
        return $extra + ['instance_id'=>(string)Str::uuid(),'server_id'=>'operativos','profile'=>'operativos','mission_name'=>'Test.Altis','mission_source'=>'Test','world_name'=>'Altis','observed_at'=>CarbonImmutable::now('UTC')->format('Y-m-d\TH:i:s.u\Z')];
    }
    private function resolve(array $extra = []): array { return (new OdinLaunchPolicy)->resolve($this->query($extra)); }

    public function test_automatic_record_is_exact_and_persistent_for_same_process(): void
    {
        $q = $this->query();
        [$code,$body] = (new OdinLaunchPolicy)->resolve($q);
        self::assertSame(200,$code); self::assertTrue($body['enabled']);
        self::assertSame(20,(int)DB::table('odin_launches')->value('operation_id'));
        self::assertSame(0,(int)DB::table('odin_launches')->value('actor_id'));
        self::assertSame($body,(new OdinLaunchPolicy)->resolve($q)[1]);
        DB::table('activities')->update(['odin_enabled'=>false]);
        CarbonImmutable::setTestNow(CarbonImmutable::now('UTC')->addMinutes(15));
        self::assertSame($body['launch_id'],$this->resolve()[1]['launch_id']);
        self::assertSame(1,DB::table('odin_launches')->count());
        (new OdinLaunchPolicy)->stop();
        self::assertSame(409,$this->resolve()[0]);
    }
    public function test_new_process_does_not_inherit_prior_skip_and_historical_policy_is_preserved(): void
    {
        DB::table('activities')->update(['odin_enabled'=>false]);
        [$code,$skip] = $this->resolve(); self::assertSame(200,$code); self::assertFalse($skip['enabled']);
        DB::table('activities')->update(['odin_enabled'=>true]);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15T19:05:00Z'));
        $this->server['desde'] = '2026-12-15T20:04:30+01:00';
        [$code,$record] = $this->resolve(); self::assertSame(200,$code); self::assertTrue($record['enabled']);
        self::assertNotSame($skip['launch_id'],$record['launch_id']);
        self::assertNotNull(DB::table('odin_launches')->where('id',$skip['launch_id'])->value('ended_at'));
    }
    public function test_manual_exception_has_priority_over_automatic_default(): void
    {
        $id=(new OdinLaunchPolicy)->reserve(['server_id'=>'operativos','profile'=>'operativos','collector_profile'=>'operativos','mission'=>'test','world'=>'altis','activity_id'=>10,'operation_id'=>20,'actor_id'=>5,'enabled'=>false,'activity_default'=>true,'override'=>false]);
        [$code,$body]=$this->resolve(); self::assertSame(200,$code); self::assertSame($id,$body['launch_id']); self::assertFalse($body['enabled']);
        Http::assertNothingSent();
        self::assertFalse($this->resolve()[1]['enabled']);
    }
    public function test_unknown_mission_simulation_stale_input_and_unlinked_event_fail_closed(): void
    {
        self::assertSame(409,$this->resolve(['mission_name'=>'Different'])[0]);
        self::assertSame(409,$this->resolve(['observed_at'=>'2026-12-15T18:30:00Z'])[0]);
        $this->mode='simulation'; self::assertSame(409,$this->resolve()[0]);
        $this->mode='windows'; $this->server['mision']['evento']['id']=999; self::assertSame(409,$this->resolve()[0]);
        $this->server['mision']['evento']['id']=20; $this->server['mision']['pbo']='Different.Altis.pbo'; self::assertSame(409,$this->resolve()[0]);
        self::assertSame(0,DB::table('odin_launches')->count());
    }
    public function test_recovery_with_new_native_instance_after_agent_identifies_event(): void
    {
        $q=$this->query(); $this->server['mision']['evento']['id']=0;
        self::assertSame(409,(new OdinLaunchPolicy)->resolve($q)[0]);
        $this->server['mision']['evento']['id']=20;
        self::assertSame(409,(new OdinLaunchPolicy)->resolve($q)[0]);
        self::assertTrue($this->resolve()[1]['enabled']);
    }
    public function test_monitor_starts_after_ten_minutes_and_verifies_real_samples(): void
    {
        $launch=$this->resolve()[1]['launch_id'];
        $monitor=app(OdinLiveMonitor::class);
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15T18:55:24Z'));
        self::assertNull($monitor->inspect());
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15T18:55:25Z'));
        self::assertSame('missing',$monitor->inspect()['status']);
        $this->server['jugadores']['actuales']=0;
        self::assertSame('waiting',$monitor->inspect()['status']);
        $this->server['jugadores']['actuales']=10;
        $session='2026-12-15-18-54-0-123-123456-1';
        $this->tail="ODIN START $session altis 850 size=30720 launch_id=$launch\nODIN PLAYER $session [80,1,\"P\",[]]";
        self::assertSame('recording',$monitor->inspect()['status']);
        $this->tail=str_replace($launch,'11111111-1111-4111-8111-111111111111',$this->tail);
        self::assertSame('unauthorized',$monitor->inspect()['status']);
    }
    public function test_telegram_deduplicates_same_state_and_notifies_recovery(): void
    {
        $launch=$this->resolve()[1]['launch_id'];
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15T18:55:25Z'));
        $telegram=new class extends TelegramService {
            public array $sent=[];
            public function sendMessage(string $chatId,string $text,?string $parseMode=null): array { $this->sent[]=$text; return []; }
        };
        $monitor=new MissionControlTelegramMonitor(new MissionControlClient(),$telegram);
        $method=new \ReflectionMethod($monitor,'checkOdin');
        $counts=['sent'=>0,'skipped'=>0,'errors'=>0];
        $args=['-123456',[1],&$counts];
        $method->invokeArgs($monitor,$args); $method->invokeArgs($monitor,$args);
        self::assertSame(1,count($telegram->sent)); self::assertStringContainsString('ODIN debía grabar',$telegram->sent[0]);
        $session='2026-12-15-18-54-0-123-123456-1';
        $this->tail="ODIN START $session altis 850 size=30720 launch_id=$launch\nODIN PLAYER $session [80,1,\"P\",[]]";
        $method->invokeArgs($monitor,$args); $method->invokeArgs($monitor,$args);
        self::assertSame(2,count($telegram->sent)); self::assertStringContainsString('ODIN está grabando',$telegram->sent[1]);
        $this->tail=''; $method->invokeArgs($monitor,$args); $method->invokeArgs($monitor,$args);
        self::assertSame(3,count($telegram->sent)); self::assertStringContainsString('ODIN debía grabar',$telegram->sent[2]);
        self::assertSame(0,$counts['errors']);
    }
}
