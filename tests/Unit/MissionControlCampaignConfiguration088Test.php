<?php

namespace Tests\Unit;

use App\Models\Activity;
use App\Models\Event;
use App\Services\MissionControl\CampaignLaunchConfiguration as Configuration;
use App\Services\MissionControl\MissionControlDashboard;
use App\Services\MissionControl\MissionControlException;
use App\Services\MissionControl\MissionControlLaunchCatalog;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class MissionControlCampaignConfiguration088Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        foreach (['events','event_status','activities','campaign','addons'] as $table) {
            Schema::dropIfExists($table);
        }
        Schema::create('campaign', static function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->boolean('persistent'); $t->string('pbo');
            $t->string('pbo_path')->nullable(); $t->unsignedBigInteger('pbo_migrated_from_activity_id')->nullable();
        });
        Schema::create('activities', static function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->unsignedBigInteger('campaign_id')->nullable();
            $t->boolean('odin_enabled'); $t->boolean('ocap')->default(false);
            $t->json('addons'); $t->string('pbo')->nullable(); $t->string('pbo_path')->nullable();
            $t->string('pbo_key')->nullable(); $t->softDeletes();
        });
        Schema::create('event_status', static function (Blueprint $t): void {
            $t->id(); $t->string('name');
        });
        Schema::create('events', static function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('activity_id'); $t->unsignedBigInteger('event_status_id');
            $t->string('name'); $t->dateTime('date'); $t->softDeletes();
        });
        Schema::create('addons', static function (Blueprint $t): void { $t->id(); $t->string('name'); $t->boolean('active')->default(true); });
        DB::table('campaign')->insert(['id'=>10,'name'=>'Pacific Shield','persistent'=>1,'pbo'=>'Pacific.Tanoa.pbo']);
        DB::table('addons')->insert([['id'=>1,'name'=>'@SQA'],['id'=>2,'name'=>'@ACE'],['id'=>3,'name'=>'@CBA']]);
        DB::table('activities')->insert([
            ['id'=>1,'campaign_id'=>10,'name'=>'Anterior','odin_enabled'=>0,'addons'=>'{"addon_ids":[1]}','deleted_at'=>null],
            ['id'=>2,'campaign_id'=>10,'name'=>'Última','odin_enabled'=>1,'addons'=>'{"addon_ids":[2,3]}','deleted_at'=>null],
            ['id'=>3,'campaign_id'=>10,'name'=>'Eliminada','odin_enabled'=>0,'addons'=>'{"addon_ids":[1]}','deleted_at'=>now()],
        ]);
        DB::table('event_status')->insert([['id'=>1,'name'=>'ACTIVO'],['id'=>2,'name'=>'BORRADOR'],['id'=>3,'name'=>'FINALIZADO']]);
        DB::table('events')->insert([
            ['id'=>10,'activity_id'=>1,'event_status_id'=>1,'name'=>'Evento activo','date'=>now('Europe/Madrid')->addDays(2)],
            ['id'=>11,'activity_id'=>2,'event_status_id'=>2,'name'=>'Próximo borrador','date'=>now('Europe/Madrid')->addDay()],
            ['id'=>12,'activity_id'=>2,'event_status_id'=>3,'name'=>'Finalizado','date'=>now('Europe/Madrid')->addHours(2)],
        ]);
    }

    private function mission(): array
    {
        return ['id'=>'campana:pacific','nombre'=>'Pacific Shield','aviso'=>'Faltan addons en el servidor',
            'campana'=>['web_id'=>10,'nombre'=>'Pacific Shield','pbo'=>'Pacific.Tanoa.pbo','pbo_existe'=>true,
                'progreso'=>['fecha'=>'2026-12-01'],'addons'=>['@SQA'],'faltan'=>['@SQA']]];
    }

    public function test_latest_non_deleted_chapter_supplies_addons_without_changing_event_identity(): void
    {
        $identity = Activity::findOrFail(1);
        $source = Configuration::source($identity);
        self::assertSame(2, $source->id);
        self::assertSame(11, Configuration::nextEvent($identity)?->id);
        $payload = Configuration::payload($source, $identity, Event::findOrFail(10), ['id'=>5,'nombre'=>'Admin'], false, true);
        self::assertSame(['@ACE','@CBA'], $payload['addons']);
        self::assertSame(1, $payload['actividad']['id']);
        self::assertSame(10, $payload['evento']['id']);
        self::assertSame(10, $payload['campana']['id']);
        self::assertArrayNotHasKey('pbo', $payload);
        self::assertArrayNotHasKey('ocap', $payload['actividad']);
        self::assertSame([1], $identity->fresh()->addons['addon_ids']);
        $entry = MissionControlLaunchCatalog::entry($identity);
        self::assertSame(['@ACE','@CBA'], $entry['addons']);
        self::assertSame(11, $entry['evento_proximo']['id']);
    }

    public function test_panel_uses_current_addons_and_keeps_saved_campaign(): void
    {
        $row = $this->mission();
        $entry = MissionControlDashboard::panelEntries([$row])[0];
        self::assertSame(['@ACE','@CBA'], $entry['addonNames']);
        self::assertSame([], $entry['missingAddons']);
        self::assertTrue($entry['configurationMismatch']);
        self::assertSame('Pacific Shield · Última', $entry['configurationSource']);
        self::assertSame(11, $entry['linkedEventId']);
        self::assertSame('BORRADOR', $entry['linkedEventStatus']);
        self::assertSame('campana:pacific', $entry['id']);
        self::assertTrue($entry['launchable']);
        self::assertSame($row['campana']['progreso'], $entry['campaignProgress']);
        $row['aviso'] = 'Falta el perfil';
        self::assertFalse(MissionControlDashboard::panelEntries([$row])[0]['launchable']);
        $row = $this->mission();
        $row['campana']['pbo_existe'] = false;
        self::assertFalse(MissionControlDashboard::panelEntries([$row])[0]['launchable']);
    }

    public function test_deactivated_addon_is_not_sent_or_treated_as_missing(): void
    {
        DB::table('addons')->where('id', 2)->update(['active'=>false]);
        $identity = Activity::findOrFail(1);
        $payload = Configuration::payload(Configuration::source($identity), $identity, null, ['id'=>5], false, false);
        self::assertSame(['@CBA'], $payload['addons']);
        self::assertSame([2,3], Activity::findOrFail(2)->addons['addon_ids']);
        DB::table('addons')->where('id', 2)->update(['active'=>true]);
        $payload = Configuration::payload(Configuration::source($identity), $identity, null, ['id'=>5], false, false);
        self::assertSame(['@ACE','@CBA'], $payload['addons']);
    }

    public function test_missing_current_addons_fail_closed(): void
    {
        DB::table('activities')->where('id', 2)->update(['addons'=>'{"addon_ids":[999]}']);
        $identity = Activity::findOrFail(1);
        $this->expectException(MissionControlException::class);
        Configuration::payload(Configuration::source($identity), $identity, null, ['id'=>5], false, false);
    }
}
