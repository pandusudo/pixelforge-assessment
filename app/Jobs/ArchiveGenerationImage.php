<?php

namespace App\Jobs;

use App\Services\GenerationImages;
use App\Services\GenerationResults;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ArchiveGenerationImage implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $timeout = 45;

    public int $uniqueFor = 360;

    public function __construct(public int $generationId) {}

    public function uniqueId(): string
    {
        return (string) $this->generationId;
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [15, 60, 120];
    }

    public function handle(GenerationResults $results, GenerationImages $images): void
    {
        $generation = $results->snapshotQuery()->where('states.status', 'succeeded')
            ->whereNull('generations.image_archived_at')->find($this->generationId);

        if ($generation !== null) {
            $images->archive($generation);
        }
    }
}
