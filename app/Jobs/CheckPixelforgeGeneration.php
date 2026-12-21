<?php

namespace App\Jobs;

use App\Actions\Pixelforge\GenerationStatusCheck;
use App\Actions\Pixelforge\RefreshGenerationStatus;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

class CheckPixelforgeGeneration implements ShouldQueue
{
    use Queueable;

    public int $timeout = 20;

    public function __construct(public int $generationId, public int $deadline) {}

    public static function enqueue(int $generationId, ?int $deadline = null): void
    {
        $due = now()->addMinute();
        $deadline ??= now()->addMinutes(15)->getTimestamp();

        if ($due->getTimestamp() <= $deadline && config('queue.default') !== 'sync') {
            try {
                self::dispatch($generationId, $deadline)->delay($due);
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    public function handle(RefreshGenerationStatus $refresh): void
    {
        if (now()->getTimestamp() <= $this->deadline
            && $refresh->check($this->generationId) !== GenerationStatusCheck::Ineligible) {
            self::enqueue($this->generationId, $this->deadline);
        }
    }
}
