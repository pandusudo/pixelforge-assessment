<?php

use App\Http\Controllers\CreditTopUpController;
use App\Http\Controllers\GenerateController;
use App\Http\Controllers\GenerationHistoryController;
use App\Http\Controllers\GenerationImageController;
use App\Http\Controllers\GenerationStatusController;
use App\Http\Controllers\GettingStartedController;
use App\Http\Controllers\RecordOnboardingVisitController;
use App\Http\Controllers\SubmitGenerationController;
use App\Http\Controllers\UpdateOnboardingController;
use App\Http\Controllers\UsageController;
use App\Services\GettingStarted;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('Landing', [
        'canRegister' => Route::has('register'),
    ]);
})->name('home');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('dashboard', function (Request $request, GettingStarted $gettingStarted) {
        return to_route($gettingStarted->tasks($request->user()) === null ? 'generate' : 'getting-started');
    })->name('dashboard');

    Route::get('dashboard/getting-started', [GettingStartedController::class, 'show'])->name('getting-started');
    Route::patch('dashboard/getting-started/tasks/{task}/skip', [GettingStartedController::class, 'skip'])
        ->whereIn('task', ['generation', 'usage', 'history'])->name('getting-started.skip');
    Route::get('generate', GenerateController::class)->name('generate');
    Route::patch('generate/onboarding', UpdateOnboardingController::class)->name('generate.onboarding.update');
    Route::patch('generate/onboarding/tasks/{task}', RecordOnboardingVisitController::class)
        ->whereIn('task', ['usage', 'history'])->name('generate.onboarding.tasks.update');
    Route::post('generate', SubmitGenerationController::class)
        ->middleware('throttle:20,1')
        ->name('generate.store');
    Route::get('generations/{generation}', GenerationStatusController::class)
        ->whereNumber('generation')
        ->name('generations.show');
    Route::get('generations/{generation}/image', [GenerationImageController::class, 'show'])
        ->whereNumber('generation')->name('generations.image');
    Route::get('generations/{generation}/download', [GenerationImageController::class, 'download'])
        ->whereNumber('generation')->name('generations.download');
    Route::get('history', GenerationHistoryController::class)->name('history');
    Route::get('usage', UsageController::class)->name('usage');
    Route::post('usage/top-ups', CreditTopUpController::class)->name('usage.top-ups.store');
});

require __DIR__.'/settings.php';
