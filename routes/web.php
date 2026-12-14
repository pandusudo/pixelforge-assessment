<?php

use App\Http\Controllers\Admin\CreditGrantsController;
use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FinanceExportController;
use App\Http\Controllers\Admin\GenerationDetailController;
use App\Http\Controllers\Admin\GenerationsController as AdminGenerationsController;
use App\Http\Controllers\Admin\UsersController as AdminUsersController;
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

Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:access-admin', 'verified'])->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('generations', AdminGenerationsController::class)->name('generations');
    Route::get('generations/{generation}', [GenerationDetailController::class, 'show'])->whereNumber('generation')->name('generation-details.show');
    Route::post('generations/{generation}/refresh-status', [GenerationDetailController::class, 'refresh'])->whereNumber('generation')->name('generation-details.refresh');
    Route::get('finance/export', FinanceExportController::class)->name('finance.export');
    Route::get('users', [AdminUsersController::class, 'index'])->name('users.index');
    Route::get('users/{user}', [AdminUsersController::class, 'show'])->whereNumber('user')->name('users.show');
    Route::post('users/{user}/admin-access', [AdminUsersController::class, 'grantAdmin'])->whereNumber('user')->name('users.admin-access.grant');
    Route::post('users/{user}/credit-grants', CreditGrantsController::class)->whereNumber('user')->name('users.credit-grants.store');
});

require __DIR__.'/settings.php';
