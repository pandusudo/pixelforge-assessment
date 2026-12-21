<?php

use App\Jobs\SendPixelforgeGeneration;
use App\Models\Generation;
use App\Services\GenerationImages;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('pixelforge:recover', function (GenerationImages $images): int {
    $submissions = $this->call('pixelforge:dispatch-submissions');
    $status = $this->call('pixelforge:reconcile');
    $images->archiveDue(enqueue: config('queue.default') === 'cloud');

    return max($submissions, $status);
})->purpose('Recover pending Pixelforge submissions, statuses, and image archives');

Schedule::command('pixelforge:recover')
    ->cron(config('services.pixelforge.recovery_cron'))->onOneServer()->withoutOverlapping(5);

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('pixelforge:dispatch-submissions', function () {
    Generation::query()->whereNull('pixelforge_id')->where('submission_status', 'sending')
        ->where('retry_at', '<=', now())->orderBy('retry_at')->orderBy('id')->limit(25)
        ->pluck('id')->each(fn (int $id) => SendPixelforgeGeneration::dispatch($id));
})->purpose('Recover pending Pixelforge submissions');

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
