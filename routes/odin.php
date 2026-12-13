<?php

use App\Http\Controllers\OdinController;
use Illuminate\Support\Facades\Route;

Route::prefix('odin')->name('odin.')->middleware('throttle:60,1')->group(function (): void {
    Route::get('/', [OdinController::class, 'index'])->name('index');
    Route::prefix('api/v1')->group(function (): void {
        Route::middleware('auth')->group(function (): void {
            Route::get('/visibilidad', [OdinController::class, 'visibilityIndex'])->name('visibility.index');
            Route::patch('/partidas/{uuid}/visibilidad', [OdinController::class, 'visibility'])->whereUuid('uuid')->name('recordings.visibility');
            Route::get('/importaciones/eventos', [\App\Http\Controllers\OdinImportController::class, 'events'])->name('imports.events');
            Route::post('/importaciones', [\App\Http\Controllers\OdinImportController::class, 'store'])->middleware('throttle:5,1,odin-import:')->name('imports.store');
            Route::post('/partidas/{uuid}/aprobaciones', [\App\Http\Controllers\OdinPublicationController::class, 'approve'])->whereUuid('uuid')->middleware('throttle:5,1,odin-approve:')->name('publications.approve');
            Route::post('/partidas/{uuid}/enlaces', [\App\Http\Controllers\OdinPublicationController::class, 'createLink'])->whereUuid('uuid')->name('links.store');
            Route::get('/partidas/{uuid}/enlaces', [\App\Http\Controllers\OdinPublicationController::class, 'links'])->whereUuid('uuid')->name('links.index');
            Route::delete('/enlaces/{id}', [\App\Http\Controllers\OdinPublicationController::class, 'revoke'])->whereUuid('id')->name('links.revoke');
        });
        Route::get('/partidas', [OdinController::class, 'recordings'])->name('recordings.index');
        Route::get('/partidas/{uuid}', [OdinController::class, 'recording'])->whereUuid('uuid')->name('recordings.show');
        Route::get('/partidas/{uuid}/contenido', [OdinController::class, 'content'])->whereUuid('uuid')->name('recordings.content');
    });
});

// The original Windows service uses a Bearer token, never browser session authorization.
Route::post('odin/api/v1/importaciones/servidor', [\App\Http\Controllers\OdinImportController::class, 'storeServer'])
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
    ->middleware('throttle:120,1,odin-server:')->name('odin.imports.server');
Route::get('odin/api/v1/importaciones/{id}', [\App\Http\Controllers\OdinImportController::class, 'show'])
    ->whereUuid('id')->middleware('throttle:120,1,odin-import-status:')->name('odin.imports.show');

Route::prefix('odin/p')->name('odin.public.')->middleware('throttle:60,1')->group(function (): void {
    Route::get('/{token}', [\App\Http\Controllers\OdinPublicationController::class, 'publicPage'])->where('token', '[a-f0-9]{64}')->name('show');
    Route::get('/{token}/contenido', [\App\Http\Controllers\OdinPublicationController::class, 'publicContent'])->where('token', '[a-f0-9]{64}')->name('content');
});

// The map resources follow the same page audience as recordings. No executable uploaded JavaScript.
Route::prefix('odin/mapa')->name('odin.maps.')->middleware('throttle:120,1,odin-map:')->group(function (): void {
    Route::get('/{world}/manifest.json', [\App\Http\Controllers\OdinMapController::class, 'manifest'])
        ->where('world', '[a-z0-9_-]{1,100}')->name('manifest');
    Route::get('/{world}/capas/{layer}', [\App\Http\Controllers\OdinMapController::class, 'layer'])
        ->where(['world' => '[a-z0-9_-]{1,100}', 'layer' => 'orografia|satellite|relieve'])->name('layer');
});

// Independent ODIN V3 addon policy; not part of Mission Control.
Route::post('odin/api/v1/lanzamientos/resolver', [\App\Http\Controllers\OdinLaunchController::class, 'resolve'])
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)
    ->middleware('throttle:120,1,odin-launch:')->name('odin.launches.resolve');

// Windows initiates all transfers; never expose a Windows path or token to the browser.
Route::prefix('odin/api/v1/archivo')->middleware('throttle:120,1,odin-archive:')
    ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class)->group(function (): void {
    Route::post('/mapas/inventario',[\App\Http\Controllers\OdinMapArchiveController::class,'inventory']);
    Route::post('/mapas/{id}/recuperar',[\App\Http\Controllers\OdinMapArchiveController::class,'restore'])->whereUuid('id');
    Route::post('/mapas/{id}/error',[\App\Http\Controllers\OdinMapArchiveController::class,'error'])->whereUuid('id');
    Route::get('/trabajos',[\App\Http\Controllers\OdinArchiveController::class,'jobs']);
    Route::get('/objetos/{id}',[\App\Http\Controllers\OdinArchiveController::class,'download'])->whereUuid('id');
    Route::post('/objetos/{id}/confirmar',[\App\Http\Controllers\OdinArchiveController::class,'ack'])->whereUuid('id');
    Route::post('/objetos/{id}/ausente',[\App\Http\Controllers\OdinArchiveController::class,'missing'])->whereUuid('id');
    Route::post('/objetos/{id}/error',[\App\Http\Controllers\OdinArchiveController::class,'error'])->whereUuid('id');
    Route::post('/objetos/{id}/recuperar',[\App\Http\Controllers\OdinArchiveController::class,'restore'])->whereUuid('id');
    Route::post('/inventario',[\App\Http\Controllers\OdinArchiveController::class,'inventory']);
    Route::post('/inventario/lote',[\App\Http\Controllers\OdinArchiveController::class,'batch']);
    Route::post('/inventario/{session}/recibo',[\App\Http\Controllers\OdinArchiveController::class,'receipt'])->where('session','[0-9-]{1,96}');
    Route::post('/sincronizado',[\App\Http\Controllers\OdinArchiveController::class,'synced']);
});
