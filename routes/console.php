<?php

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
