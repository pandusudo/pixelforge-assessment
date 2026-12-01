<?php

use App\Http\Controllers\GenerateController;
use App\Http\Controllers\GenerationHistoryController;
use App\Http\Controllers\GenerationStatusController;
use App\Http\Controllers\SubmitGenerationController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    return to_route($request->user() ? 'generate' : 'login');
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('generate', GenerateController::class)->name('generate');
    Route::post('generate', SubmitGenerationController::class)
        ->middleware('throttle:20,1')
        ->name('generate.store');
    Route::get('generations/{generation}', GenerationStatusController::class)
        ->whereNumber('generation')
        ->name('generations.show');
    Route::get('history', GenerationHistoryController::class)->name('history');
    Route::inertia('usage', 'Usage')->name('usage');
});

require __DIR__.'/settings.php';
