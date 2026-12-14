<?php

namespace App\Console\Commands;

use App\Actions\Pixelforge\RefreshGenerationStatus;
use Illuminate\Console\Command;

class ReconcilePixelforgeGenerations extends Command
{
    protected $signature = 'pixelforge:reconcile';

    protected $description = 'Refresh stale active generations from Pixelforge';

    public function handle(RefreshGenerationStatus $refresh): int
    {
        $refresh->checkDue();

        return self::SUCCESS;
    }
}
