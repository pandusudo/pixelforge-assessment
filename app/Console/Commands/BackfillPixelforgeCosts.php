<?php

namespace App\Console\Commands;

use App\Services\PixelforgeGenerationCost;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use stdClass;

class BackfillPixelforgeCosts extends Command
{
    protected $signature = 'pixelforge:backfill-costs';

    protected $description = 'Record costs for terminal Pixelforge snapshots that have no cost yet';

    public function handle(PixelforgeGenerationCost $calculator): int
    {
        $updated = 0;
        $incomplete = 0;

        DB::table('pixelforge_generation_states')
            ->select('id', 'status', 'snapshot')
            ->whereIn('status', ['succeeded', 'failed'])
            ->whereNull('actual_cost_quarter_nanodollars')
            ->eachById(function (stdClass $state) use ($calculator, &$updated, &$incomplete): void {
                $snapshot = json_decode($state->snapshot);
                $costs = $calculator->calculate($state->status, $snapshot instanceof stdClass ? $snapshot : null);

                if ($costs === null) {
                    $incomplete++;
                    $this->warn("Incomplete or invalid billing data for {$state->id}.");

                    return;
                }

                $updated += DB::table('pixelforge_generation_states')
                    ->where('id', $state->id)
                    ->where('status', $state->status)
                    ->whereNull('actual_cost_quarter_nanodollars')
                    ->update($costs);
            }, count: 200);

        $this->info("Recorded costs for {$updated} generations. {$incomplete} still lack valid billing data.");

        return self::SUCCESS;
    }
}
