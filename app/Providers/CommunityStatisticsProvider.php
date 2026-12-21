<?php
namespace App\Providers;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
class CommunityStatisticsProvider extends ServiceProvider
{
    public function boot(): void
    {
        if($this->app->runningInConsole()) {
            $this->app->booted(function (): void {
                Schedule::command('estadisticas:actualizar')->everyFiveMinutes()->withoutOverlapping(30);
                // Reconciles imports processed by old workers without exposing GLOBAL.
                Schedule::command('odin:verificar-global --limit=3')->everyFiveMinutes()->withoutOverlapping(20);
            });
        }
    }
}
