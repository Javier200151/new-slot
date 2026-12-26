<?php

namespace Tests\Unit;

use App\Models\Activity;
use App\Services\MissionControl\MissionControlLaunchCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class MissionControlLaunchCatalog086Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('events');
        Schema::dropIfExists('event_status');
        Schema::dropIfExists('activities');
        Schema::create('activities', static function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->softDeletes();
        });
        Schema::create('event_status', static function (Blueprint $t): void {
            $t->id(); $t->string('name');
        });
        Schema::create('events', static function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('activity_id'); $t->unsignedBigInteger('event_status_id');
            $t->string('name'); $t->dateTime('date'); $t->softDeletes();
        });
        DB::table('activities')->insert(['id' => 247, 'name' => 'DAILY ROUTINE']);
        DB::table('event_status')->insert([
            ['id' => 1, 'name' => 'ACTIVO'],
            ['id' => 2, 'name' => 'BORRADOR'],
            ['id' => 3, 'name' => 'FINALIZADO'],
        ]);
    }

    public function test_no_event_is_valid_as_an_unlinked_activity(): void
    {
        self::assertNull(MissionControlLaunchCatalog::nextEvent(Activity::findOrFail(247)));
    }

    public function test_nearest_active_or_draft_future_event_wins(): void
    {
        $now = now('Europe/Madrid');
        DB::table('events')->insert([
            ['id'=>1,'activity_id'=>247,'event_status_id'=>1,'name'=>'Antiguo','date'=>$now->copy()->subDay()->toDateTimeString()],
            ['id'=>2,'activity_id'=>247,'event_status_id'=>3,'name'=>'Finalizado futuro','date'=>$now->copy()->addHour()->toDateTimeString()],
            ['id'=>3,'activity_id'=>247,'event_status_id'=>2,'name'=>'Borrador cercano','date'=>$now->copy()->addHours(2)->toDateTimeString()],
            ['id'=>4,'activity_id'=>247,'event_status_id'=>1,'name'=>'Activo lejano','date'=>$now->copy()->addDays(3)->toDateTimeString()],
        ]);
        $event = MissionControlLaunchCatalog::nextEvent(Activity::findOrFail(247));
        self::assertSame(3, $event?->id);
        self::assertSame('BORRADOR', $event?->eventStatus?->name);
    }

    public function test_private_route_does_not_replace_public_activity_visibility(): void
    {
        $routes = file_get_contents(base_path('routes/api.php'));
        self::assertStringContainsString("'/mission-control/catalogo-actividades'", $routes);
        $public = file_get_contents(app_path('Support/PublicApiData.php'));
        self::assertStringContainsString("whereHas('events'", $public);
    }

    public function test_unsigned_private_catalogue_request_is_rejected(): void
    {
        $this->getJson('/api/mission-control/catalogo-actividades')
            ->assertStatus(401);
    }
}
