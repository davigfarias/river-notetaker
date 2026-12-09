<?php

use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\EnsureAdminToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('users', [UserController::class, 'store'])
        ->middleware(['throttle:admin', EnsureAdminToken::class])
        ->name('users.store');

    Route::post('sessions', [SessionController::class, 'store'])
        ->middleware('throttle:sessions')
        ->name('sessions.store');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('sessions/current', [SessionController::class, 'show'])->name('sessions.current.show');
        Route::delete('sessions/current', [SessionController::class, 'destroy'])->name('sessions.current.destroy');
    });
});
