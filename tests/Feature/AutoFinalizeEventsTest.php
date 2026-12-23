<?php

namespace Tests\Feature;

use App\Models\Event;
use App\Services\AutoFinalizeEventsService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AutoFinalizeEventsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('event_status', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
        });

        Schema::create('events', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('activity_id')->nullable();
            $table->dateTime('date')->nullable();
            $table->unsignedBigInteger('event_status_id');
            $table->timestamp('event_news_finalized_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        DB::table('event_status')->insert([
            ['id' => 1, 'name' => 'ACTIVO'],
            ['id' => 2, 'name' => 'FINALIZADO'],
            ['id' => 3, 'name' => 'BORRADOR'],
            ['id' => 4, 'name' => 'CANCELADO'],
        ]);
    }

    private function event(string $start, int $status = 1, bool $trashed = false): int
    {
        return (int) DB::table('events')->insertGetId([
            'date' => $start,
            'event_status_id' => $status,
            'deleted_at' => $trashed ? now() : null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_auto_close_uses_start_plus_48_hours_and_ignores_other_states_and_deleted_events(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-23 20:00:00'));
        $exact = $this->event('2026-12-21 20:00:00');
        $old = $this->event('2026-12-19 20:00:00');
        $notYet = $this->event('2026-12-21 20:00:01');
        $draft = $this->event('2026-12-19 20:00:00', 3);
        $cancelled = $this->event('2026-12-19 20:00:00', 4);
        $closed = $this->event('2026-12-19 20:00:00', 2);
        $deleted = $this->event('2026-12-19 20:00:00', 1, true);

        $service = new AutoFinalizeEventsService();
        self::assertSame(['finalized' => 0, 'pending' => 2, 'errors' => 0], $service->run(true));
        self::assertSame(1, DB::table('events')->where('id', $exact)->value('event_status_id'));

        self::assertSame(['finalized' => 2, 'pending' => 0, 'errors' => 0], $service->run());
        self::assertSame(2, DB::table('events')->where('id', $exact)->value('event_status_id'));
        self::assertSame(2, DB::table('events')->where('id', $old)->value('event_status_id'));
        foreach ([$notYet, $draft, $cancelled, $closed, $deleted] as $id) {
            self::assertSame(match ($id) {
                $notYet => 1, $draft => 3, $cancelled => 4, $closed => 2, $deleted => 1,
            }, DB::table('events')->where('id', $id)->value('event_status_id'));
        }
        self::assertSame(['finalized' => 0, 'pending' => 0, 'errors' => 0], $service->run());
        self::assertNull(Event::findOrFail($old)->event_news_finalized_at);
    }

    public function test_artisan_command_supports_dry_run_and_scheduler_registration(): void
    {
        $this->travelTo(\Carbon\CarbonImmutable::parse('2026-12-23 20:00:00'));
        $id = $this->event('2026-12-21 19:59:59');

        $this->artisan('events:auto-finalize --dry-run')->assertSuccessful();
        self::assertSame(1, DB::table('events')->where('id', $id)->value('event_status_id'));
        $this->artisan('events:auto-finalize')->assertSuccessful();
        self::assertSame(2, DB::table('events')->where('id', $id)->value('event_status_id'));

        $schedule = file_get_contents(base_path('routes/console.php'));
        self::assertStringContainsString("Schedule::command('events:auto-finalize')->everyMinute()->withoutOverlapping()", $schedule);
    }
}
