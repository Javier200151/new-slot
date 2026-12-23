<?php

namespace Tests\Feature;

use App\Http\Controllers\CommunityForumController;
use App\Models\Status;
use App\Models\User;
use Illuminate\Http\Request;
use Mockery;
use Tests\TestCase;

class ForumMarkAllRead075Test extends TestCase
{
    public function test_unread_page_offers_csrf_protected_bulk_action(): void
    {
        $source = file_get_contents(resource_path('views/community/forum/index.blade.php'));
        self::assertIsString($source);
        self::assertStringContainsString("route('community.forum.mark-all-read')", $source);
        self::assertStringContainsString('@csrf', $source);
        self::assertStringContainsString('Marcar todos como leídos', $source);
        self::assertStringContainsString('($forumUnreadCount ?? 0) > 0', $source);
    }

    public function test_bulk_read_updates_both_baselines_and_returns_to_unread_page(): void
    {
        $user = Mockery::mock(User::class)->makePartial();
        $user->shouldReceive('hasRole')->with('admin')->once()->andReturn(false);
        $user->shouldReceive('save')->once()->andReturn(true);
        $status = new Status();
        $status->name = 'ACTIVO';
        $user->setRelation('status', $status);

        $request = Request::create('/foro/nuevos-mensajes/marcar-leidos', 'POST');
        $request->setUserResolver(static fn () => $user);
        $response = app(CommunityForumController::class)->markAllRead($request);

        self::assertSame(route('community.forum.unread'), $response->getTargetUrl());
        self::assertNotNull($user->forum_unread_baseline_at);
        self::assertEquals($user->forum_unread_baseline_at, $user->diary_unread_baseline_at);
    }
}
