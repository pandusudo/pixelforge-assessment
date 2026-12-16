<?php

use App\Http\Controllers\Admin\DashboardController as AdminDashboardController;
use App\Http\Controllers\Admin\FinanceExportController;
use App\Http\Controllers\Admin\GenerationsController as AdminGenerationsController;
use App\Http\Controllers\Admin\UsersController as AdminUsersController;
use App\Http\Controllers\GenerationController;
use App\Http\Controllers\GenerationImageController;
use App\Http\Controllers\GettingStartedController;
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

// App routes for verified users.
Route::middleware(['auth', 'verified'])->group(function () {
    // Direct users to onboarding or the generation workspace.
    Route::get('dashboard', function (Request $request, GettingStarted $gettingStarted) {
        return to_route($gettingStarted->tasks($request->user()) === null ? 'generate' : 'getting-started');
    })->name('dashboard');

    Route::get('dashboard/getting-started', [GettingStartedController::class, 'show'])->name('getting-started');
    Route::patch('dashboard/getting-started/tasks/{task}/skip', [GettingStartedController::class, 'skip'])
        ->whereIn('task', ['generation', 'usage', 'history'])
        ->name('getting-started.skip');

    // Open the generation form, submit requests, and track onboarding.
    Route::prefix('generate')->group(function () {
        Route::get('/', [GenerationController::class, 'create'])->name('generate');
        Route::post('/', [GenerationController::class, 'store'])
            ->middleware('throttle:20,1')
            ->name('generate.store');

        Route::patch('onboarding', [GettingStartedController::class, 'updateStep'])->name('generate.onboarding.update');
        Route::patch('onboarding/tasks/{task}', [GettingStartedController::class, 'recordVisit'])
            ->whereIn('task', ['usage', 'history'])
            ->name('generate.onboarding.tasks.update');
    });

    // Check status, preview, or download an owned generation.
    Route::prefix('generations/{generation}')->name('generations.')->group(function () {
        Route::get('/', [GenerationController::class, 'show'])
            ->whereNumber('generation')
            ->name('show');
        Route::get('image', [GenerationImageController::class, 'show'])
            ->whereNumber('generation')
            ->name('image');
        Route::get('download', [GenerationImageController::class, 'download'])
            ->whereNumber('generation')
            ->name('download');
    });

    Route::get('history', [GenerationController::class, 'index'])->name('history');

    // Review credit usage and buy demo credits.
    Route::prefix('usage')->controller(UsageController::class)->group(function () {
        Route::get('/', 'index')->name('usage');
        Route::post('top-ups', 'storeTopUp')->name('usage.top-ups.store');
    });
});

// Reporting and account management for verified admins.
Route::prefix('admin')->name('admin.')->middleware(['auth', 'can:access-admin', 'verified'])->group(function () {
    Route::get('/', AdminDashboardController::class)->name('dashboard');
    Route::get('finance/export', FinanceExportController::class)->name('finance.export');

    // Inspect generations and refresh their provider status.
    Route::prefix('generations')->controller(AdminGenerationsController::class)->group(function () {
        Route::get('/', 'index')->name('generations');
        Route::get('{generation}', 'show')
            ->whereNumber('generation')
            ->name('generation-details.show');
        Route::post('{generation}/refresh-status', 'refresh')
            ->whereNumber('generation')
            ->name('generation-details.refresh');
    });

    // View users and grant admin access or credits.
    Route::prefix('users')->name('users.')->controller(AdminUsersController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{user}', 'show')
            ->whereNumber('user')
            ->name('show');
        Route::post('{user}/admin-access', 'grantAdmin')
            ->whereNumber('user')
            ->name('admin-access.grant');
        Route::post('{user}/credit-grants', 'grantCredits')
            ->whereNumber('user')
            ->name('credit-grants.store');
    });
});

require __DIR__.'/settings.php';
