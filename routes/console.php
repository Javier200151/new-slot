<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('notifications:cleanup')
    ->dailyAt('03:30')
    ->timezone('Europe/Madrid')
    ->withoutOverlapping();

Schedule::command('activitylog:clean --force')
    ->dailyAt('03:30')
    ->timezone('Europe/Madrid')
    ->withoutOverlapping();

Schedule::command('community:birthdays')
    ->dailyAt('00:00')
    ->timezone('Europe/Madrid')
    ->withoutOverlapping();

Schedule::command('homepage:refresh-google-photos')
    ->dailyAt('04:15')
    ->timezone('Europe/Madrid')
    ->withoutOverlapping();


Schedule::command('discord:refresh-invite')
    ->dailyAt('04:25')
    ->timezone('Europe/Madrid')
    ->withoutOverlapping();

Schedule::command('treasury:sync-monthly-control')
    ->monthlyOn(15, '00:15')
    ->timezone('Europe/Madrid')
    ->withoutOverlapping();

// Requires an operational Laravel scheduler (php artisan schedule:run every minute).
Schedule::command('wiki:revoke-pending')->everyMinute()->withoutOverlapping();

// Completa tiradas aunque todos los espectadores hayan cerrado la página.
Schedule::call(fn () => app(\App\Services\CommunityRaffleService::class)->settleDue())
    ->everyMinute()->name('community-raffle-settle')->withoutOverlapping();

// La sincronización PBO/HTML se activa por eventos mediante la cola pbo-sync.
// sqa:sync-pbos continúa disponible únicamente para recuperación manual.

// Avisos de archivos y arranque automático: Windows es el único encargado de arrancar.
Schedule::command('sqa:mission-control-telegram')->everyMinute()->withoutOverlapping(15);

// Entradas de changelog programadas: solamente publicaciones pendientes.
Schedule::command('changelog:notify-publications')->everyMinute()->withoutOverlapping();

// Complete/expire roulette rooms independently of event spectators and Reverb clients.
Schedule::call(fn () => app(\App\Services\CommunityRouletteService::class)->refreshDueRooms())
    ->everyTenSeconds()->name('community-roulette-lifecycle')->withoutOverlapping();

Schedule::command('odin:archivo --aplicar')->everyFiveMinutes()->withoutOverlapping();

// Cartography cache uses the same durable Windows archive. Legacy retirement is explicit only.
Schedule::command('odin:mapas-archivo --aplicar')->everyFiveMinutes()->withoutOverlapping();

// Daily check; manager renews only after 30 days, retries failures on subsequent days.
Schedule::command('instagram:refresh-token')->dailyAt('04:35')->timezone('Europe/Madrid')->withoutOverlapping();

// Cierra únicamente los eventos ACTIVO con 48 horas cumplidas desde su inicio.
// Usa el guardado del modelo (auditoría + AAR) y nunca toca borradores/cancelados.
Schedule::command('events:auto-finalize')->everyMinute()->withoutOverlapping();
