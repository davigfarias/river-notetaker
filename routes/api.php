<?php

use App\Http\Controllers\Api\V1\DisciplineController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\ExportFileController;
use App\Http\Controllers\Api\V1\HistoricalEventController;
use App\Http\Controllers\Api\V1\OptionController;
use App\Http\Controllers\Api\V1\PastoralAdviceController;
use App\Http\Controllers\Api\V1\PlannerController;
use App\Http\Controllers\Api\V1\PrincipleStudyReportController;
use App\Http\Controllers\Api\V1\PrincipleTopicController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Http\Controllers\Api\V1\SessionController;
use App\Http\Controllers\Api\V1\UserController;
use App\Http\Middleware\EnsureAdminToken;
use App\Http\Middleware\EnsureUserAccessToken;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::post('users', [UserController::class, 'store'])
        ->middleware(['throttle:admin', EnsureAdminToken::class])
        ->name('users.store');

    Route::post('sessions', [SessionController::class, 'store'])
        ->middleware('throttle:sessions')
        ->name('sessions.store');

    Route::get('exports/{export}/file', ExportFileController::class)
        ->middleware('signed')
        ->whereNumber('export')
        ->name('exports.file');

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('sessions/current', [SessionController::class, 'show'])->name('sessions.current.show');
        Route::delete('sessions/current', [SessionController::class, 'destroy'])->name('sessions.current.destroy');

        Route::middleware(EnsureUserAccessToken::class)->group(function (): void {
            Route::get('search', [SearchController::class, 'index'])->name('search.index');

            Route::get('planners', [PlannerController::class, 'index'])->name('planners.index');
            Route::post('planners', [PlannerController::class, 'store'])->name('planners.store');

            Route::get('principle-topics', [PrincipleTopicController::class, 'index'])->name('principle-topics.index');
            Route::post('principle-topics', [PrincipleTopicController::class, 'store'])->name('principle-topics.store');
            Route::get('reports/principles-to-study', [PrincipleStudyReportController::class, 'show'])->name('reports.principles-to-study.show');

            Route::get('exports', [ExportController::class, 'index'])->name('exports.index');
            Route::delete('exports/{export}', [ExportController::class, 'destroy'])->whereNumber('export')->name('exports.destroy');

            Route::get('options', [OptionController::class, 'index'])->name('options.index');

            Route::get('historical-events', [HistoricalEventController::class, 'index'])->name('historical-events.index');
            Route::post('historical-events', [HistoricalEventController::class, 'store'])->name('historical-events.store');
            Route::patch('historical-events/{historicalEvent}', [HistoricalEventController::class, 'update'])->whereNumber('historicalEvent')->name('historical-events.update');
            Route::delete('historical-events/{historicalEvent}', [HistoricalEventController::class, 'destroy'])->whereNumber('historicalEvent')->name('historical-events.destroy');

            Route::get('pastoral-advices', [PastoralAdviceController::class, 'index'])->name('pastoral-advices.index');
            Route::post('pastoral-advices', [PastoralAdviceController::class, 'store'])->name('pastoral-advices.store');
            Route::patch('pastoral-advices/{pastoralAdvice}', [PastoralAdviceController::class, 'update'])->whereNumber('pastoralAdvice')->name('pastoral-advices.update');
            Route::get('pastoral-advice-categories', [PastoralAdviceController::class, 'categories'])->name('pastoral-advice-categories.index');

            Route::get('disciplines', [DisciplineController::class, 'index'])->name('disciplines.index');
            Route::post('disciplines', [DisciplineController::class, 'store'])->name('disciplines.store');
            Route::patch('disciplines/{discipline}', [DisciplineController::class, 'update'])->whereNumber('discipline')->name('disciplines.update');
            Route::delete('disciplines/{discipline}', [DisciplineController::class, 'destroy'])->whereNumber('discipline')->name('disciplines.destroy');
        });
    });
});
