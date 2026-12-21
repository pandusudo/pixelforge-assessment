<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class UsageTest extends TestCase
{
    use RefreshDatabase;

    public function test_usage_only_counts_owned_billed_generations(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        foreach ([
            ['gen_first', $owner, 'succeeded', 5],
            ['gen_latest', $owner, 'succeeded', 10],
            ['gen_other', $otherUser, 'succeeded', 20],
            ['gen_queued', $owner, 'queued', null],
            ['gen_processing', $owner, 'processing', null],
            ['gen_failed', $owner, 'failed', 0],
            ['gen_unbilled', $owner, 'succeeded', null],
        ] as [$id, $user, $status, $cost]) {
            $user->generations()->create(['pixelforge_id' => $id, 'prompt' => $id]);
            DB::table('pixelforge_generation_states')->insert([
                'id' => $id,
                'status' => $status,
                'snapshot' => '{}',
                'actual_cost_quarter_nanodollars' => $cost,
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($owner)->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->component('Usage')
            ->where('creditBalance.available', '5.00')
            ->where('creditBalance.reserved', '0.00')
            ->where('totalSpent', '0.00000000375')
            ->where('billedCount', 2)
            ->has('charges.data', 2)
            ->where('charges.data.0.prompt', 'gen_latest')
            ->where('charges.data.0.actualCost', '0.0000000025')
            ->where('charges.data.1.prompt', 'gen_first'));
    }

    public function test_usage_requires_authentication(): void
    {
        $this->get(route('usage'))->assertRedirect(route('login'));
    }
}
