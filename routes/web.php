<?php

use App\Http\Controllers\GenerationHistoryController;
use App\Http\Controllers\PromptModerationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return to_route($request->user() ? 'generate' : 'login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('generate', 'Generate')->name('generate');
    Route::post('/generate/moderation', PromptModerationController::class)
        ->middleware('throttle:20,1')
        ->name('generate.moderation');
    Route::get('history', GenerationHistoryController::class)->name('history');
    Route::inertia('usage', 'Usage')->name('usage');
});

require __DIR__.'/settings.php';
