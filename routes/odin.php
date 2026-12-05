<?php

use App\Http\Controllers\OdinController;
use Illuminate\Support\Facades\Route;

Route::prefix('odin')->name('odin.')->middleware(['auth', 'throttle:60,1'])->group(function (): void {
    Route::get('/', [OdinController::class, 'index'])->name('index');
    Route::prefix('api/v1')->group(function (): void {
        Route::post('/importaciones', [\App\Http\Controllers\OdinImportController::class, 'store'])->middleware('throttle:5,1')->name('imports.store');
        Route::get('/importaciones/{id}', [\App\Http\Controllers\OdinImportController::class, 'show'])->whereUuid('id')->name('imports.show');
        Route::get('/partidas', [OdinController::class, 'recordings'])->name('recordings.index');
        Route::get('/partidas/{uuid}', [OdinController::class, 'recording'])->whereUuid('uuid')->name('recordings.show');
        Route::get('/partidas/{uuid}/contenido', [OdinController::class, 'content'])->whereUuid('uuid')->name('recordings.content');
    });
});
