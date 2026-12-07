<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PublicFooterNavigation;
use App\Support\PublicNavigation;
use App\Support\PublicQuickAccessNavigation;
use Illuminate\Support\Facades\DB;
use App\Models\Status;
use Mockery;
use Tests\TestCase;

class OdinNavigationTest extends TestCase
{
    use \Tests\Support\OdinPageFixture;
    public function test_odin_is_available_and_can_be_saved_in_all_three_editors(): void
    {
        $this->installOdinPage();
        $item = ['type' => 'link', 'destination' => 'odin', 'label' => 'Odín', 'visible_to' => ['ACTIVO']];
        $this->assertArrayNotHasKey('page:odin', PublicNavigation::destinations());

        foreach ([PublicNavigation::editorState([])['available'], PublicFooterNavigation::catalog(), PublicQuickAccessNavigation::catalog()] as $catalog) {
            $entry = collect($catalog)->firstWhere('destination', 'odin');
            $this->assertNotNull($entry);
            $this->assertSame('Odín', $entry['label']);
        }

        $this->assertEquals([$item], PublicNavigation::normalizeEditorState([$item]));
        $this->assertEquals([$item], PublicFooterNavigation::validateAndNormalize([$item]));
        $this->assertEquals([$item + ['icon' => 'map']], PublicQuickAccessNavigation::validateAndNormalize([$item + ['icon' => 'map']]));
        $this->assertSame(route('odin.index'), PublicNavigation::itemUrl($item));
        $this->assertFalse(PublicNavigation::itemIsExternal($item));
    }

    public function test_odin_navigation_respects_feature_flag_and_page_audience(): void
    {
        $this->installOdinPage();
        $item = ['type' => 'link', 'destination' => 'odin', 'label' => 'Odín', 'icon' => 'map'];
        $this->assertTrue(PublicNavigation::canDisplayNavigationItem($item));
        $this->assertEquals([$item], PublicQuickAccessNavigation::visibleItems([$item]));

        DB::table('pages')->where('slug', 'odin')->update(['visible_to' => json_encode(['ACTIVO'])]);
        $this->assertFalse(PublicNavigation::canDisplayNavigationItem($item));
        foreach (['ACTIVO', 'RECLUTA'] as $status) {
            $user = Mockery::mock(User::class)->makePartial();
            $user->shouldReceive('hasRole')->with('admin')->andReturn(false);
            $user->setRelation('status', new Status(['name' => $status]));
            $this->actingAs($user);
            $expected = $status === 'ACTIVO';
            $this->assertSame($expected, PublicNavigation::canDisplayNavigationItem($item));
            $this->assertSame($expected ? [$item] : [], PublicNavigation::visibleChildren([$item], true));
            $this->assertEquals($expected ? [$item] : [], PublicQuickAccessNavigation::visibleItems([$item], true));
        }
        config(['odin.enabled' => false]);
        $this->assertFalse(PublicNavigation::canDisplayNavigationItem($item));
    }
}
