<?php

namespace Tests\Feature;

use App\Models\ForumCategory;
use Tests\TestCase;

class ForumDynamicRoutesTest extends TestCase
{
    public function test_category_and_thread_urls_use_the_category_slug_directly(): void
    {
        $this->assertSame(
            url('/foro/general'),
            route('community.forum.category', 'general'),
        );

        $this->assertSame(
            url('/foro/general/6'),
            route('community.forum.show', ['general', 6]),
        );
    }

    public function test_old_category_url_is_kept_only_as_a_legacy_redirect_route(): void
    {
        $this->assertSame(
            url('/area/foro/categoria/general'),
            route('community.forum.category.legacy', 'general'),
        );

        $this->assertSame(
            url('/area/foro/categoria/general'),
            route('community.forum.category.store.legacy', 'general'),
        );
    }


    public function test_new_messages_and_mark_all_read_use_forum_root(): void
    {
        $this->assertSame(url('/foro'), route('community.forum.home'));
        $this->assertSame(url('/foro/nuevos-mensajes'), route('community.forum.unread'));
        $this->assertSame(url('/foro/nuevos-mensajes/marcar-leidos'), route('community.forum.mark-all-read'));
        $this->assertSame(url('/foro/changelog'), route('community.changelog.index'));
        $this->assertSame(url('/foro/diario'), route('community.diary.index'));
        $this->assertSame(url('/foro/diario/15'), route('community.diary.show', 15));
        $this->assertSame(url('/foro/general/6/votacion'), route('community.polls.store-for-post', ['general', 6]));
    }

    public function test_legacy_forum_gets_redirect_to_canonical_paths(): void
    {
        // El middleware auth exige login; comprobamos la propia definición de la ruta.
        $route = \Illuminate\Support\Facades\Route::getRoutes()->match(
            \Illuminate\Http\Request::create('/area/foro/nuevos-mensajes', 'GET')
        );
        $this->assertSame('area/foro/{path?}', $route->uri());
        $this->assertContains('GET', $route->methods());

        $this->withoutMiddleware();
        $this->get('/area/foro/nuevos-mensajes?filtro=poll')
            ->assertRedirect(url('/foro/nuevos-mensajes?filtro=poll'));
        $this->get('/area/foro/categoria/general')
            ->assertRedirect(url('/foro/general'));
        $this->get('/area/foro')
            ->assertRedirect(url('/foro'));
        $this->get('/area/diario/15')
            ->assertRedirect(url('/foro/diario/15'));
    }

    public function test_internal_forum_paths_cannot_be_reused_as_dynamic_category_slugs(): void
    {
        $this->assertContains('diario', ForumCategory::RESERVED_SLUGS);
        $this->assertContains('categoria', ForumCategory::RESERVED_SLUGS);
        $this->assertContains('changelog', ForumCategory::RESERVED_SLUGS);
        $this->assertContains('nuevos-mensajes', ForumCategory::RESERVED_SLUGS);
        $this->assertContains('personal', ForumCategory::RESERVED_SLUGS);
    }
}
