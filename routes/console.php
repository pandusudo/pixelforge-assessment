<?php

use App\Jobs\SendPixelforgeGeneration;
use App\Models\Generation;
use App\Services\GenerationImages;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Schedule::command('pixelforge:reconcile')->everyMinute();
Schedule::call(fn () => app(GenerationImages::class)->archiveDue())
    ->name('pixelforge:archive-images')->everyMinute()->withoutOverlapping(2);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pixelforge:dispatch-submissions', function () {
    Generation::query()->whereNull('pixelforge_id')->where('submission_status', 'sending')
        ->where('retry_at', '<=', now())->orderBy('retry_at')->orderBy('id')->limit(25)
        ->pluck('id')->each(fn (int $id) => SendPixelforgeGeneration::dispatch($id));
})->purpose('Recover pending Pixelforge submissions');

Schedule::command('pixelforge:dispatch-submissions')->everyMinute()->withoutOverlapping();

Artisan::command('pixelforge:retry-submission {submission_id}', function () {
    $row = Generation::query()->where('submission_id', $this->argument('submission_id'))->first();
    if ($row === null || ! Generation::query()->whereKey($row->id)->whereNull('pixelforge_id')
        ->where('submission_status', 'review')->update([
            'submission_status' => 'sending',
            'submission_attempts' => 0,
            'retry_at' => now(),
        ])) {
        $this->error('No matching submission needs review.');

        return 1;
    }

    SendPixelforgeGeneration::dispatch($row->id);

    return 0;
})->purpose('Replay an unconfirmed Pixelforge submission after reviewing provider records');
