<?php

namespace Tests\Feature;

use App\Services\MissionControl\MissionControlClient;
use App\Services\MissionControl\MissionControlException;
use App\Services\Odin\OdinLaunchPolicy;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

final class OdinLaunchPolicyTest extends TestCase
{
    private const URL = '/odin/api/v1/lanzamientos/resolver';
    private const TOKEN = 'test-only-new-launch-token';
    private const IMPORT_TOKEN = 'test-only-separate-import-token';
    private const NOW = '2026-12-07T16:30:00.1234567Z';

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-07T16:30:00.123456Z'));
        DB::statement('CREATE TABLE activities (id INTEGER PRIMARY KEY, ocap INTEGER DEFAULT 1, deleted_at TEXT)');
        DB::statement('CREATE TABLE events (id INTEGER PRIMARY KEY, activity_id INTEGER, deleted_at TEXT)');
        DB::statement('INSERT INTO activities (id) VALUES (10)');
        DB::statement('INSERT INTO events VALUES (449,10,NULL)');
        (require database_path('migrations/2026_12_05_220000_create_odin_foundation.php'))->up();
        (require database_path('migrations/2026_12_07_160000_extend_odin_server_imports.php'))->up();
        (require database_path('migrations/2026_12_07_180000_add_odin_launch_policies.php'))->up();
        config([
            'odin.enabled' => true, 'odin.server' => 'operativos', 'odin.launch_enabled' => true,
            'odin.launch_token_hash' => hash('sha256', self::TOKEN),
            'odin.import_token_hash' => hash('sha256', self::IMPORT_TOKEN),
            'odin.launch_profiles' => ['operativos-1' => 'rpt-profile', 'other' => 'other'],
            'odin.launch_profile_standard' => 'operativos-1', 'odin.launch_profiles_standard' => [], 'odin.launch_window_seconds' => 120,
            'odin.queue_connection' => 'sync',
        ]);
        Storage::fake('odin');
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    private function payload(): array
    {
        return ['actividad' => ['id' => 10, 'ocap' => true], 'evento' => ['id' => 449],
            'pbo' => ['nombre' => 'Academia.Altis.pbo'], 'actor' => ['id' => 1, 'nombre' => 'Test']];
    }

    private function reserve(?bool $override = null): string
    {
        return (new OdinLaunchPolicy)->request($this->payload(), $override, new MissionControlClient);
    }

    private function query(array $extra = []): array
    {
        return $extra + ['instance_id' => (string) Str::uuid(), 'server_id' => 'operativos', 'profile' => 'operativos-1',
            'mission_name' => 'Academia.Altis', 'mission_source' => 'Academia', 'world_name' => 'Altis', 'observed_at' => self::NOW];
    }

    private function resolve(array $input, string $token = self::TOKEN)
    {
        return $this->postJson(self::URL, $input, ['Authorization' => 'Bearer '.$token]);
    }

    private function upload(string $launch, string $profile = 'rpt-profile', string $id = '2026-12-7-16-30-10-123-587214-1', string $world = 'Altis')
    {
        $plain = "ODIN START $id $world 850 combat odin2 bob1 combat3 serverOnly1 medical2 ordnance2 vehicle1 flight1 turret1 markers1 size=30720 launch_id=$launch\n".
            "ODIN PLAYER $id [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n";
        return $this->post('/odin/api/v1/importaciones/servidor', [
            'rpt' => UploadedFile::fake()->createWithContent('odin.rpt.gz', gzencode($plain)),
            'odin_session_id' => $id, 'profile' => $profile, 'mission_name' => 'Academia',
        ], ['Authorization' => 'Bearer '.self::IMPORT_TOKEN, 'Accept' => 'application/json']);
    }

    public function test_launch_uses_new_token_and_scope_not_the_collector_token(): void
    {
        $this->reserve();
        $this->postJson(self::URL, $this->query())->assertUnauthorized();
        $this->resolve($this->query(), self::IMPORT_TOKEN)->assertUnauthorized();
        $this->resolve($this->query(['server_id' => 'other']))->assertForbidden();
        $this->resolve($this->query(['profile' => 'unknown']))->assertForbidden();
        self::assertSame('pending', DB::table('odin_launches')->value('state'));
    }

    public function test_default_false_and_exception_true_are_independent_from_ocap_and_payload(): void
    {
        $payload = $this->payload();
        $original = $payload;
        $policy = new OdinLaunchPolicy;
        $id = $policy->request($payload, null, new MissionControlClient);
        self::assertSame($original, $payload);
        $query = $this->query();
        $this->resolve($query)->assertOk()->assertExactJson(['instance_id' => $query['instance_id'], 'launch_id' => $id, 'enabled' => false]);
        $enabled = $this->reserve(true);
        $this->resolve($this->query())->assertOk()->assertJsonPath('launch_id', $enabled)->assertJsonPath('enabled', true);
        self::assertFalse((bool) DB::table('activities')->value('odin_enabled'));
        self::assertTrue((bool) DB::table('activities')->value('ocap'));
        DB::table('activities')->update(['odin_enabled' => true]);
        $disabled = $this->reserve(false);
        $this->resolve($this->query())->assertOk()->assertJsonPath('launch_id', $disabled)->assertJsonPath('enabled', false);
        self::assertTrue((bool) DB::table('activities')->value('odin_enabled'));
    }

    public function test_instance_is_idempotent_and_cannot_be_claimed_twice(): void
    {
        $id = $this->reserve(true);
        $query = $this->query();
        $this->resolve($query)->assertOk()->assertJsonPath('launch_id', $id);
        $this->resolve($query)->assertOk()->assertJsonPath('launch_id', $id);
        $this->resolve($this->query())->assertNoContent();
        $this->resolve(array_replace($query, ['profile' => 'other']))->assertConflict();
        self::assertSame($query['instance_id'], DB::table('odin_launches')->value('instance_id'));
    }

    public function test_no_match_is_autonomous_and_does_not_claim_a_later_request(): void
    {
        $query = $this->query();
        $this->resolve($query)->assertNoContent();
        $id = $this->reserve(true);
        $this->resolve($query)->assertNoContent();
        $this->resolve($this->query(['world_name' => 'Tanoa']))->assertNoContent();
        $this->resolve($this->query(['mission_name' => 'Academia2.Altis']))->assertNoContent();
        $this->resolve($this->query(['profile' => 'other']))->assertNoContent();
        $this->resolve($this->query(['observed_at' => '2026-12-07T16:29:59.9999999Z']))->assertNoContent();
        $this->resolve($this->query(['mission_name' => 'C:\\missions\\Academia.Altis.pbo']))->assertOk()->assertJsonPath('launch_id', $id);
    }

    public function test_expired_cancelled_and_ambiguous_requests_are_not_claimed(): void
    {
        $id = $this->reserve();
        (new OdinLaunchPolicy)->cancel($id);
        $this->resolve($this->query())->assertNoContent();
        $id = $this->reserve();
        DB::table('odin_launches')->where('id', $id)->update(['expires_at' => '2026-12-07 16:29:59.000000']);
        $this->resolve($this->query())->assertNoContent();
        $id = $this->reserve();
        $clone = (array) DB::table('odin_launches')->where('id', $id)->first();
        $clone['id'] = (string) Str::uuid();
        DB::table('odin_launches')->insert($clone);
        $query = $this->query();
        $this->resolve($query)->assertConflict();
        $this->resolve($query)->assertConflict();
        self::assertSame(0, DB::table('odin_launches')->where('state', 'claimed')->count());
    }

    public function test_unresolved_request_is_not_silently_superseded(): void
    {
        $this->reserve(true);
        $this->expectException(MissionControlException::class);
        $this->reserve(false);
    }

    public function test_multiple_authenticated_sessions_link_to_same_event_without_duplicate_recordings(): void
    {
        $id = $this->reserve(true);
        $this->resolve($this->query())->assertOk();
        $this->upload($id)->assertAccepted()->assertJsonPath('estado', 'lista');
        $this->upload($id)->assertAccepted()->assertJsonPath('estado', 'lista');
        $this->upload($id, 'rpt-profile', '2026-12-7-16-31-10-123-587214-2')->assertAccepted()->assertJsonPath('estado', 'lista');
        self::assertSame(2, DB::table('odin_recordings')->where('launch_id', $id)->where('operation_id', 449)->count());
    }

    public function test_disabled_unclaimed_wrong_profile_and_wrong_terrain_never_auto_associate(): void
    {
        $disabled = $this->reserve(false);
        $this->resolve($this->query())->assertOk();
        $this->upload($disabled)->assertAccepted()->assertJsonPath('estado', 'error');
        $id = $this->reserve(true);
        $this->upload($id)->assertAccepted()->assertJsonPath('estado', 'error');
        $this->resolve($this->query())->assertOk();
        $this->upload($id, 'other', '2026-12-7-16-32-10-123-587214-3')->assertAccepted()->assertJsonPath('estado', 'error');
        $this->upload($id, 'rpt-profile', '2026-12-7-16-33-10-123-587214-4', 'Tanoa')->assertAccepted()->assertJsonPath('estado', 'error');
        self::assertSame(0, DB::table('odin_recordings')->count());
    }

    public function test_manual_copy_cannot_claim_a_launch_but_identical_collector_receipt_can_attach_it(): void
    {
        $launch = $this->reserve(true);
        $this->resolve($this->query())->assertOk();
        $session = '2026-12-7-16-30-10-123-587214-1';
        $plain = "ODIN START $session Altis 850 combat odin2 bob1 combat3 serverOnly1 medical2 ordnance2 vehicle1 flight1 turret1 markers1 size=30720 launch_id=$launch\n".
            "ODIN PLAYER $session [1,2,\"P\",\"G\",[1,2,3],[0,1,0],[]]\n";
        $importId = (string) Str::uuid();
        DB::table('odin_imports')->insert(['id' => $importId, 'server_id' => 'operativos', 'sha256' => hash('sha256', $plain),
            'uploaded_by' => 1, 'status' => 'pendiente', 'created_at' => now(), 'updated_at' => now()]);
        Storage::disk('odin')->put('imports/'.$importId.'.rpt', $plain);
        (new \App\Services\Odin\OdinImportService)->process($importId, new \App\Services\Odin\OdinRptParser);
        $record = DB::table('odin_recordings')->first();
        self::assertNull($record->operation_id);
        self::assertNull($record->launch_id);
        $this->upload($launch)->assertAccepted()->assertJsonPath('estado', 'lista')->assertJsonPath('id', $importId);
        $after = DB::table('odin_recordings')->first();
        self::assertSame($record->id, $after->id);
        self::assertSame($launch, $after->launch_id);
        self::assertSame(449, (int) $after->operation_id);
        self::assertSame(1, DB::table('odin_revisions')->count());
    }

    public function test_multiple_standard_profiles_require_explicit_selection_without_changing_launcher_payload(): void
    {
        config([
            'odin.launch_profiles' => ['operativos-1' => 'rpt-profile', 'other' => 'other', 'third' => 'third-rpt', 'multi' => 'multi-rpt', 'campaign' => 'campaign-rpt'],
            'odin.launch_profiles_standard' => ['operativos-1' => 'Martes', 'other' => 'Viernes', 'third' => 'Sábado'],
            'odin.launch_profile_multiclanes' => 'multi', 'odin.launch_profile_campaign' => 'campaign',
        ]);
        $policy = new OdinLaunchPolicy;
        self::assertSame(['operativos-1' => 'Martes', 'other' => 'Viernes', 'third' => 'Sábado'], $policy::profileOptions('standard'));
        self::assertSame(['multi' => 'multi'], $policy::profileOptions('multiclanes'));
        self::assertSame(['campaign' => 'campaign'], $policy::profileOptions('campaign'));
        foreach ([null, 'multi', 'unlisted'] as $profile) {
            try {
                $policy->request($this->payload(), true, new MissionControlClient, $profile);
                self::fail('A standard launch needs an explicitly authorized standard profile.');
            } catch (MissionControlException $e) {
                self::assertSame(0, DB::table('odin_launches')->count());
            }
        }
        $payload = $this->payload();
        $original = $payload;
        $id = $policy->request($payload, true, new MissionControlClient, 'other');
        self::assertSame($original, $payload);
        $this->resolve($this->query())->assertNoContent();
        $this->resolve($this->query(['profile' => 'third']))->assertNoContent();
        $this->resolve($this->query(['profile' => 'other']))->assertOk()->assertJsonPath('launch_id', $id);
        $this->resolve($this->query(['profile' => 'other']))->assertNoContent();
        $this->upload($id, 'rpt-profile')->assertAccepted()->assertJsonPath('estado', 'error');
        $this->upload($id, 'other', '2026-12-7-16-30-10-123-587214-2')->assertAccepted()->assertJsonPath('estado', 'lista');
        self::assertSame(1, DB::table('odin_recordings')->where('launch_id', $id)->where('operation_id', 449)->count());
        self::assertFalse((bool) DB::table('activities')->value('odin_enabled'));
        self::assertTrue((bool) DB::table('activities')->value('ocap'));
    }

    public function test_invalid_standard_profile_list_does_not_fall_back_to_legacy_profile(): void
    {
        foreach ([null, 'not-json', ['unknown' => 'Unknown'], ['operativos-1' => ''], ['operativos-1']] as $invalid) {
            config(['odin.launch_profiles_standard' => $invalid]);
            self::assertFalse(OdinLaunchPolicy::readyFor('standard'));
            self::assertSame([], OdinLaunchPolicy::profileOptions('standard'));
        }
        config(['odin.launch_profiles_standard' => []]);
        self::assertTrue(OdinLaunchPolicy::readyFor('standard'));
        self::assertSame(['operativos-1' => 'operativos-1'], OdinLaunchPolicy::profileOptions('standard'));
        $this->reserve(true);
        self::assertSame('operativos-1', DB::table('odin_launches')->value('profile'));
    }

    public function test_multiclan_profile_is_fixed_and_cannot_use_standard_selection(): void
    {
        config(['odin.launch_profile_multiclanes' => 'other']);
        $payload = $this->payload() + ['perfil' => 'multiclanes'];
        $policy = new OdinLaunchPolicy;
        try {
            $policy->request($payload, false, new MissionControlClient, 'operativos-1');
            self::fail('A standard profile must not be used for Multiclanes.');
        } catch (MissionControlException $e) {
            self::assertSame(0, DB::table('odin_launches')->count());
        }
        $id = $policy->request($payload, false, new MissionControlClient);
        $this->resolve($this->query())->assertNoContent();
        $this->resolve($this->query(['profile' => 'other']))->assertOk()->assertJsonPath('launch_id', $id)->assertJsonPath('enabled', false);
    }

    public function test_malformed_timestamp_and_disabled_feature_do_not_resolve(): void
    {
        $this->resolve($this->query(['observed_at' => '2026-02-31T16:30:00Z']))->assertUnprocessable();
        config(['odin.launch_enabled' => false]);
        $this->resolve($this->query())->assertNotFound();
        self::assertNull((new OdinLaunchPolicy)->request($this->payload(), null, new MissionControlClient));
    }
}
