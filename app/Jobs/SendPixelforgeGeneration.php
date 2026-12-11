<?php

namespace App\Jobs;

use App\Actions\Pixelforge\SubmitGeneration;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendPixelforgeGeneration implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 20;

    public function __construct(public int $generationId) {}

    public function handle(SubmitGeneration $submit): void
    {
        $submit->handle($this->generationId);
    }
}
