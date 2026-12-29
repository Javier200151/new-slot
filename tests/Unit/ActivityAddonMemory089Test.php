<?php

namespace Tests\Unit;

use App\Models\Activity;
use App\Support\ActivityAddonMemory as Memory;
use App\Support\ActivityAddons;
use App\Support\ActivityAddonsHtml;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

final class ActivityAddonMemory089Test extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::dropIfExists('activities');
        Schema::dropIfExists('addons');
        Schema::create('activities', static function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->json('addons')->nullable(); $t->softDeletes(); $t->timestamps();
        });
        Schema::create('addons', static function (Blueprint $t): void {
            $t->id(); $t->string('name'); $t->boolean('active')->default(true);
            $t->string('description')->nullable(); $t->boolean('mandatory')->default(false);
            $t->string('download_url')->nullable();
        });
        DB::table('addons')->insert([
            ['id'=>1,'name'=>'@Hatchet Framework - Stable Version','active'=>false],
            ['id'=>2,'name'=>'@Hatchet H-60 pack - Stable Version','active'=>false],
            ['id'=>3,'name'=>'@Hatchet_H-60','active'=>true],
            ['id'=>4,'name'=>'@ACE','active'=>true],
        ]);
        DB::table('activities')->insert([
            ['id'=>10,'name'=>'INTO THE BADLANDS','addons'=>'{"addon_ids":[1,2,3],"other":"keep"}','updated_at'=>'2026-12-01 10:00:00'],
            ['id'=>11,'name'=>'Otra actividad','addons'=>'{"addon_ids":[1,4]}','updated_at'=>'2026-12-01 10:00:00'],
            ['id'=>12,'name'=>'No seleccionados','addons'=>'{"addon_ids":[4]}','updated_at'=>'2026-12-01 10:00:00'],
        ]);
    }

    private function activity(): Activity
    {
        return Activity::query()->findOrFail(10);
    }

    private function store(array $data): void
    {
        DB::table('activities')->where('id', 10)->update(['addons'=>json_encode($data, JSON_THROW_ON_ERROR)]);
    }

    public function test_inactive_addons_remain_historical_but_never_appear_in_launch_catalog_or_html(): void
    {
        $activity = $this->activity();
        self::assertSame([1,2,3], ActivityAddons::ids($activity));
        self::assertSame([3], ActivityAddons::activeIds($activity));
        self::assertSame(['@Hatchet_H-60'], ActivityAddons::names($activity));
        self::assertSame([10=>['@Hatchet_H-60']], ActivityAddons::namesForActivities([$activity]));
        self::assertSame([], ActivityAddons::missingIds($activity));
        $html = ActivityAddonsHtml::forActivity($activity);
        self::assertStringContainsString('@Hatchet_H-60', $html);
        self::assertStringNotContainsString('Stable Version', $html);
        $notice = Memory::notice($activity)->toHtml();
        self::assertStringContainsString('@Hatchet Framework - Stable Version', $notice);
        self::assertStringContainsString('@Hatchet H-60 pack - Stable Version', $notice);
    }

    public function test_backfill_and_reactivation_restore_selection_but_keep_the_notice(): void
    {
        Memory::rememberForCatalogueIds([1,2]);
        Memory::rememberForCatalogueIds([1,2]); // idempotent
        self::assertSame([1,2], $this->activity()->addons['remembered_addon_ids']);
        self::assertSame([1], Activity::findOrFail(11)->addons['remembered_addon_ids']);
        self::assertArrayNotHasKey('remembered_addon_ids', Activity::findOrFail(12)->addons);
        self::assertSame('2026-12-01 10:00:00', DB::table('activities')->where('id',10)->value('updated_at'));
        DB::table('addons')->where('id', 1)->update(['active'=>true]);
        self::assertSame([1,3], ActivityAddons::activeIds($this->activity()));
        self::assertSame([1,2], Memory::remembered($this->activity()));
        self::assertStringContainsString('Reactivado', Memory::notice($this->activity())->toHtml());
    }

    public function test_regular_edit_keeps_suspensions_and_forgetting_is_per_activity_and_permanent(): void
    {
        $this->store(Memory::selectionData($this->activity(), [3,4]));
        self::assertSame([3,4,1,2], $this->activity()->addons['addon_ids']);
        self::assertSame('keep', $this->activity()->addons['other']);
        self::assertSame([1,2], Memory::remembered($this->activity()));
        $this->store(Memory::forgetData($this->activity()));
        DB::table('addons')->whereIn('id', [1,2])->update(['active'=>true]);
        Memory::rememberForCatalogueIds([1,2]);
        self::assertSame([3,4], ActivityAddons::activeIds($this->activity()));
        self::assertSame([], Memory::remembered($this->activity()));
        self::assertSame([1,4], ActivityAddons::activeIds(Activity::findOrFail(11)));
    }

    public function test_future_deactivation_is_remembered_and_inactive_input_cannot_add_new_items(): void
    {
        DB::table('addons')->where('id', 3)->update(['active'=>false]);
        Memory::rememberForCatalogueIds([3]);
        self::assertContains(3, Memory::remembered($this->activity()));
        $other = Activity::findOrFail(12);
        self::assertSame([4], Memory::selectionData($other, [1,4,999])['addon_ids']);
        $model = file_get_contents(app_path('Models/Addon.php'));
        self::assertStringContainsString("wasChanged('active')", $model);
        self::assertStringContainsString('rememberForCatalogueIds', $model);
    }
}
