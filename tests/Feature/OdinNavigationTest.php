<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\PublicFooterNavigation;
use App\Support\PublicNavigation;
use App\Support\PublicQuickAccessNavigation;
use Mockery;
use Tests\TestCase;

class OdinNavigationTest extends TestCase
{
    public function test_odin_is_available_and_can_be_saved_in_all_three_editors(): void
    {
        $item = ['type' => 'link', 'destination' => 'odin', 'label' => 'Odín', 'visible_to' => ['ACTIVO']];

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

    public function test_odin_navigation_respects_feature_flag_and_existing_view_permission(): void
    {
        $item = ['type' => 'link', 'destination' => 'odin', 'label' => 'Odín', 'icon' => 'map'];
        config(['odin.enabled' => true]);
        $this->assertFalse(PublicNavigation::canDisplayNavigationItem($item));

        foreach ([[false, false], [false, true], [true, false]] as [$admin, $permission]) {
            $user = Mockery::mock(User::class)->makePartial();
            $user->shouldReceive('hasRole')->with('admin')->andReturn($admin);
            $user->shouldReceive('can')->with('odin.view')->andReturn($permission);
            $user->setRelation('status', null);
            $this->actingAs($user);
            $expected = $admin || $permission;
            $this->assertSame($expected, PublicNavigation::canDisplayNavigationItem($item));
            $this->assertSame($expected ? [$item] : [], PublicNavigation::visibleChildren([$item], true));
            $this->assertEquals($expected ? [$item] : [], PublicQuickAccessNavigation::visibleItems([$item], true));
        }

        config(['odin.enabled' => false]);
        $this->assertFalse(PublicNavigation::canDisplayNavigationItem($item));
        $this->assertSame([], PublicQuickAccessNavigation::visibleItems([$item], true));
    }
}
