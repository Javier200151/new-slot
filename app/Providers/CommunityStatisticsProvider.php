<?php
namespace App\Providers;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\ServiceProvider;
class CommunityStatisticsProvider extends ServiceProvider
{
    public function boot(): void
    {
        if($this->app->runningInConsole()) {
            $this->app->booted(fn()=>Schedule::command('estadisticas:actualizar')->everyFiveMinutes()->withoutOverlapping(30));
        }
    }
}
