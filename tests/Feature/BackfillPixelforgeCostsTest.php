<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Fixtures\PixelforgePricing;
use Tests\TestCase;

class BackfillPixelforgeCostsTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_records_missing_terminal_costs_and_can_be_run_again(): void
    {
        Http::preventStrayRequests();
        $states = DB::table('pixelforge_generation_states');
        $usage = PixelforgePricing::billedUsage();

        foreach ([
            ['gen_succeeded', 'succeeded', $usage, null, null],
            ['gen_failed', 'failed', [], null, null],
            ['gen_incomplete', 'succeeded', [], null, null],
            ['gen_processing', 'processing', $usage, null, null],
            ['gen_recorded', 'succeeded', $usage, 1, 5],
        ] as [$id, $status, $snapshot, $providerCost, $actualCost]) {
            $states->insert([
                'id' => $id,
                'status' => $status,
                'snapshot' => json_encode($snapshot + ['status' => $status], JSON_THROW_ON_ERROR),
                'provider_cost_nanodollars' => $providerCost,
                'actual_cost_quarter_nanodollars' => $actualCost,
                'updated_at' => now(),
            ]);
        }

        $this->artisan('pixelforge:backfill-costs')
            ->expectsOutput('Incomplete or invalid billing data for gen_incomplete.')
            ->expectsOutput('Recorded costs for 2 generations. 1 still lack valid billing data.')
            ->assertSuccessful();

        $this->artisan('pixelforge:backfill-costs')
            ->expectsOutput('Incomplete or invalid billing data for gen_incomplete.')
            ->expectsOutput('Recorded costs for 0 generations. 1 still lack valid billing data.')
            ->assertSuccessful();

        foreach ([
            ['gen_succeeded', 373875000, 1869375000],
            ['gen_failed', 0, 0],
            ['gen_incomplete', null, null],
            ['gen_processing', null, null],
            ['gen_recorded', 1, 5],
        ] as [$id, $providerCost, $actualCost]) {
            $this->assertDatabaseHas('pixelforge_generation_states', [
                'id' => $id,
                'provider_cost_nanodollars' => $providerCost,
                'actual_cost_quarter_nanodollars' => $actualCost,
            ]);
        }
    }
}
