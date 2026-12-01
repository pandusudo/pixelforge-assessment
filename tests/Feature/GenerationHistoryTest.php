<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class GenerationHistoryTest extends TestCase
{
    use RefreshDatabase;

    public function test_history_only_shows_owned_generations_with_webhook_status(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();

        $owner->generations()->create(['pixelforge_id' => 'gen_owned', 'prompt' => 'Completed prompt']);
        $owner->generations()->create(['pixelforge_id' => 'gen_queued', 'prompt' => 'Queued prompt']);
        $owner->generations()->create(['prompt' => 'Unconfirmed submission']);
        $otherUser->generations()->create(['pixelforge_id' => 'gen_other', 'prompt' => 'Private prompt']);

        foreach (['gen_owned', 'gen_other', 'gen_orphan'] as $id) {
            DB::table('pixelforge_generation_states')->insert([
                'id' => $id,
                'status' => 'succeeded',
                'snapshot' => '{"image_url":"https://example.com/image.png"}',
                'actual_cost_quarter_nanodollars' => 5,
                'updated_at' => now(),
            ]);
        }

        $this->actingAs($owner)->get(route('history'))->assertInertia(fn (Assert $page) => $page
            ->component('History')
            ->has('generations', 2)
            ->where('generations.0.prompt', 'Queued prompt')
            ->where('generations.0.status', 'Queued')
            ->where('generations.1.prompt', 'Completed prompt')
            ->where('generations.1.status', 'Succeeded')
            ->where('generations.1.imageUrl', 'https://example.com/image.png')
            ->where('generations.1.actualCost', '0.00000000125'));
    }

    public function test_history_requires_authentication(): void
    {
        $this->get(route('history'))->assertRedirect(route('login'));
    }
}
