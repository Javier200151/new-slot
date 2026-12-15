<?php

namespace Tests\Feature;

use App\Services\HomepageGooglePhotosService;
use App\Services\HomepageInstagramService;
use App\Services\HomepageVodService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('homepage_settings', function (Blueprint $table): void {
            $table->id();
            $table->boolean('recruitment_open')->default(false);
            $table->json('section_order')->nullable();
            $table->string('contact_email')->nullable();
            $table->string('instagram_url')->nullable();
            $table->string('x_url')->nullable();
            $table->string('youtube_url')->nullable();
            $table->text('discord_invite_url')->nullable();
            $table->text('google_photos_url')->nullable();
            $table->string('news_title')->default('Actualidad de Squad ALPHA');
            $table->text('news_intro')->nullable();
            $table->string('streams_title')->default('Últimos VODs de la comunidad');
            $table->text('streams_intro')->nullable();
            $table->timestamps();
        });

        DB::table('homepage_settings')->insert([
            'recruitment_open' => false,
            'instagram_url' => 'https://www.instagram.com/squadalpha_es/',
            'x_url' => 'https://x.com/SquadALPHA_ES',
            'youtube_url' => 'https://www.youtube.com/c/SquadALPHA',
            'discord_invite_url' => 'https://discord.gg/squadalpha-test',
            'news_title' => 'Actualidad de Squad ALPHA',
            'streams_title' => 'Últimos VODs de la comunidad',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::create('homepage_news', function (Blueprint $table): void {
            $table->id();
            $table->string('title', 180);
            $table->text('excerpt')->nullable();
            $table->longText('body')->nullable();
            $table->string('image')->nullable();
            $table->string('external_url')->nullable();
            $table->boolean('is_published')->default(true);
            $table->timestamp('published_at')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(100);
            $table->timestamps();
            $table->softDeletes();
        });

        // Tablas leídas por la portada y su cabecera; todas son SQLite :memory:.
        Schema::create('community_clips', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->nullable();
            $table->foreignId('event_id')->nullable();
            $table->string('platform')->nullable();
            $table->string('external_id')->nullable();
            $table->string('title')->nullable();
            $table->string('url')->nullable();
            $table->boolean('is_visible')->default(true);
            $table->timestamp('clip_created_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });
        Schema::create('community_clip_likes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_clip_id');
            $table->foreignId('user_id');
        });
        Schema::create('community_clip_comments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_clip_id');
            $table->foreignId('user_id');
            $table->text('body');
        });
        Schema::create('clip_year_contests', function (Blueprint $table): void {
            $table->id();
            $table->unsignedSmallInteger('year')->unique();
            $table->boolean('enabled')->default(false);
            $table->dateTime('nomination_starts_at');
            $table->dateTime('nomination_ends_at');
            $table->dateTime('voting_starts_at');
            $table->dateTime('voting_ends_at');
            $table->timestamps();
        });
        Schema::create('clip_year_nominations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('contest_id');
            $table->foreignId('community_clip_id');
            $table->foreignId('user_id');
            $table->boolean('is_approved')->default(true);
        });
        Schema::create('clip_year_votes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('nomination_id');
            $table->foreignId('user_id');
            $table->unsignedTinyInteger('skulls');
        });

        $this->mock(HomepageVodService::class)
            ->shouldReceive('latest')
            ->once()
            ->with(6)
            ->andReturn(collect());

        $this->mock(HomepageInstagramService::class)
            ->shouldReceive('latest')
            ->once()
            ->with(3)
            ->andReturn(collect());

        $this->mock(HomepageGooglePhotosService::class)
            ->shouldReceive('latest')
            ->once()
            ->andReturnUsing(fn (): Collection => collect());
    }

    /**
     * A basic test example.
     */
    public function test_homepage_renders_the_responsive_public_navigation(): void
    {
        $response = $this->get('/');

        $response
            ->assertOk()
            ->assertSee('data-nav-toggle', escape: false)
            ->assertSee('aria-controls="public-navigation"', escape: false)
            ->assertSee('data-nav-menu', escape: false)
            ->assertSee('Iniciar sesión')
            ->assertSee('Crear cuenta')
            ->assertSee('Grupo de Simulación Táctica en Arma 3 y Arma Reforger')
            ->assertSee('Squad ALPHA en X')
            ->assertSee('Squad ALPHA en Instagram')
            ->assertSee('Squad ALPHA en YouTube')
            ->assertSee('Servidor de Discord de Squad ALPHA')
            ->assertSee('Volver arriba ↑')
            ->assertDontSee('id="clip-awards-results"', false)
            ->assertSeeInOrder(['id="inicio"', 'id="actualidad"', 'id="home-instagram"', 'id="home-photos"', 'id="vods"', 'id="alistamiento"'], false);
    }
    public function test_homepage_displays_five_ranked_visible_clips_from_last_completed_edition(): void
    {
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('nick');
            $table->softDeletes();
        });
        Schema::create('community_clip_protagonists', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('community_clip_id');
            $table->foreignId('user_id');
        });
        DB::table('users')->insert(['id' => 1, 'nick' => 'Finalista']);
        foreach ([2025, 2026] as $year) {
            DB::table('clip_year_contests')->insert([
                'id' => $year, 'year' => $year, 'enabled' => $year === 2026,
                'nomination_starts_at' => now()->subDays(30), 'nomination_ends_at' => now()->subDays(20),
                'voting_starts_at' => now()->subDays(19),
                'voting_ends_at' => $year === 2025 ? now()->subDay() : now()->addDay(),
            ]);
        }
        foreach (range(1, 8) as $id) {
            DB::table('community_clips')->insert([
                'id' => $id, 'title' => 'Finalista clip '.$id, 'platform' => 'youtube',
                'is_visible' => $id !== 7, 'clip_created_at' => now(),
            ]);
            DB::table('clip_year_nominations')->insert([
                'id' => $id, 'contest_id' => 2025, 'community_clip_id' => $id,
                'user_id' => 1, 'is_approved' => $id !== 8,
            ]);
            DB::table('clip_year_votes')->insert([
                'nomination_id' => $id, 'user_id' => 2, 'skulls' => $id >= 7 ? 5 : max(1, 6 - $id),
            ]);
        }
        $this->get('/')->assertOk()
            ->assertSee('Clip del año 2025')
            ->assertSeeInOrder(['id="actualidad"', 'id="clip-awards-results"', 'id="home-instagram"', 'id="home-photos"', 'id="vods"', 'id="alistamiento"'], false)
            ->assertSeeInOrder(['1.º puesto', 'Finalista clip 1', '2.º puesto', 'Finalista clip 2', '3.º puesto', 'Finalista clip 3', '4.º puesto', 'Finalista clip 4', '5.º puesto', 'Finalista clip 5'])
            ->assertDontSee('Finalista clip 6')->assertDontSee('Finalista clip 7')->assertDontSee('Finalista clip 8');
    }
    public function test_homepage_respects_saved_order_and_keeps_contact_last(): void
    {
        DB::table('homepage_settings')->update(['section_order' => json_encode([
            ['section' => 'vods'], ['section' => 'photos'], ['section' => 'news'],
            ['section' => 'instagram'], ['section' => 'awards'], ['section' => 'contact'], ['section' => 'vods'],
        ])]);
        $this->get('/')->assertOk()
            ->assertSee('href="#alistamiento"', false)
            ->assertSee('href="#vods" class="scroll-indicator"', false)
            ->assertSeeInOrder(['id="inicio"', 'id="vods"', 'id="home-photos"', 'id="actualidad"', 'id="home-instagram"', 'id="alistamiento"'], false)
            ->assertDontSee('id="clip-awards-results"', false);
    }
}
