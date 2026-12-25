<?php

namespace Tests\Unit;

use App\Services\MissionControl\MissionControlOdinSource;
use App\Services\MissionControl\MissionControlDashboard;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class MissionControlCampaignSelection085Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('events');
        Schema::dropIfExists('event_status');
        Schema::dropIfExists('activities');
        Schema::dropIfExists('campaign');
        Schema::create('campaign', static function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->boolean('persistent');
            $t->string('pbo')->nullable(); $t->string('pbo_path')->nullable();
            $t->unsignedBigInteger('pbo_migrated_from_activity_id')->nullable();
        });
        Schema::create('activities', static function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->unsignedBigInteger('campaign_id')->nullable();
            $t->boolean('odin_enabled')->default(false); $t->string('pbo')->nullable();
            $t->string('pbo_path')->nullable(); $t->softDeletes();
        });
        Schema::create('event_status', static function (Blueprint $t): void {
            $t->id(); $t->string('name');
        });
        Schema::create('events', static function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('activity_id'); $t->unsignedBigInteger('event_status_id');
            $t->string('name'); $t->dateTime('date')->nullable(); $t->softDeletes();
        });
        DB::table('campaign')->insert(['id'=>10,'name'=>'Pacific Shield','persistent'=>1,
            'pbo'=>'CO@64HC3_Pacific_Shield.Tanoa.pbo',
            'pbo_path'=>'campaign-pbos/10/CO@64HC3_Pacific_Shield.Tanoa.pbo',
            'pbo_migrated_from_activity_id'=>1]);
        DB::table('activities')->insert([
            ['id'=>1,'campaign_id'=>10,'name'=>'Antigua','odin_enabled'=>0,'pbo'=>null,'pbo_path'=>null],
            ['id'=>2,'campaign_id'=>10,'name'=>'Ultima','odin_enabled'=>1,'pbo'=>null,'pbo_path'=>null],
        ]);
        DB::table('event_status')->insert([
            ['id'=>1,'name'=>'ACTIVO'],['id'=>2,'name'=>'FINALIZADO'],
        ]);
    }

    public function test_campaign_without_active_event_uses_latest_activity(): void
    {
        $row = ['id'=>'campana:pacific-shield',
            'campana'=>['web_id'=>10,'pbo'=>'CO@64HC3_Pacific_Shield.Tanoa.pbo']];
        $owner = MissionControlOdinSource::resolve($row);
        self::assertSame(2, $owner?->id);
        self::assertTrue((bool) $owner->odin_enabled);
        self::assertNull(MissionControlOdinSource::activeEventForActivity($owner));
    }

    public function test_active_event_overrides_latest_activity_and_closed_events_do_not(): void
    {
        DB::table('events')->insert([
            ['id'=>10,'activity_id'=>1,'event_status_id'=>1,'name'=>'Operativo activo','date'=>'2026-12-26 20:00:00'],
            ['id'=>11,'activity_id'=>2,'event_status_id'=>2,'name'=>'Finalizado','date'=>'2026-12-27 20:00:00'],
        ]);
        $row = ['id'=>'archivo:CO@64HC3_Pacific_Shield.Tanoa.pbo',
            'archivo'=>['pbo'=>'CO@64HC3_Pacific_Shield.Tanoa.pbo']];
        $owner = MissionControlOdinSource::resolve($row);
        self::assertSame(1, $owner?->id);
        self::assertFalse((bool) $owner->odin_enabled);
        self::assertSame(10, MissionControlOdinSource::activeEventForActivity($owner)?->id);
    }

    public function test_unrelated_or_ambiguous_campaign_does_not_set_odin(): void
    {
        self::assertNull(MissionControlOdinSource::resolve(['id'=>'campana:desconocida']));
        self::assertNull(MissionControlOdinSource::resolve(['id'=>'archivo:otra.Tanoa.pbo',
            'archivo'=>['pbo'=>'otra.Tanoa.pbo']]));
        $row = ['id'=>'campana:pacific-shield',
            'campana'=>['web_id'=>10,'pbo'=>'Otra.Tanoa.pbo']];
        self::assertNull(MissionControlOdinSource::resolve($row));
    }

    public function test_panel_exposes_linked_campaign_activity_without_changing_pbo_selection(): void
    {
        $row = ['id'=>'campana:pacific-shield', 'nombre'=>'Pacific Shield',
            'campana'=>['web_id'=>10,'pbo'=>'CO@64HC3_Pacific_Shield.Tanoa.pbo',
                'pbo_existe'=>true]];
        $entry = MissionControlDashboard::panelEntries([$row])[0];
        self::assertSame('campana:pacific-shield', $entry['id']);
        self::assertSame('Pacific Shield', $entry['name']);
        self::assertSame(2, $entry['activityId']);
        self::assertSame('Ultima', $entry['activityName']);
        self::assertTrue($entry['odinDefault']);
    }
}
