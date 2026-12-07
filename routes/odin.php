<?php

use App\Http\Controllers\OdinController;
use Illuminate\Support\Facades\Route;

Route::prefix('odin')->name('odin.')->middleware('throttle:60,1')->group(function (): void {
    Route::get('/', [OdinController::class, 'index'])->name('index');
    Route::prefix('api/v1')->group(function (): void {
        Route::middleware('auth')->group(function (): void {
            Route::post('/importaciones', [\App\Http\Controllers\OdinImportController::class, 'store'])->middleware('throttle:5,1,odin-import:')->name('imports.store');
            Route::get('/importaciones/{id}', [\App\Http\Controllers\OdinImportController::class, 'show'])->whereUuid('id')->name('imports.show');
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

Route::prefix('odin/p')->name('odin.public.')->middleware('throttle:60,1')->group(function (): void {
    Route::get('/{token}', [\App\Http\Controllers\OdinPublicationController::class, 'publicPage'])->where('token', '[a-f0-9]{64}')->name('show');
    Route::get('/{token}/contenido', [\App\Http\Controllers\OdinPublicationController::class, 'publicContent'])->where('token', '[a-f0-9]{64}')->name('content');
});
