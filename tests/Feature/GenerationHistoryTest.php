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
            ->has('generations.data', 2)
            ->where('generations.data.0.prompt', 'Queued prompt')
            ->where('generations.data.0.status', 'Queued')
            ->where('generations.data.1.prompt', 'Completed prompt')
            ->where('generations.data.1.status', 'Succeeded')
            ->where('generations.data.1.imageUrl', 'https://example.com/image.png')
            ->where('generations.data.1.actualCost', '0.00000000125'));
    }

    public function test_filtering_precedes_pagination_and_includes_local_failures(): void
    {
        $owner = User::factory()->create();
        $owner->generations()->create(['prompt' => 'Rejected request', 'submission_status' => 'rejected']);
        for ($i = 0; $i < 26; $i++) {
            $owner->generations()->create(['prompt' => 'Sending', 'submission_status' => 'sending']);
        }

        $this->actingAs($owner)->get(route('history', ['status' => 'Sending', 'page' => 2]))
            ->assertInertia(fn (Assert $page) => $page->has('generations.data', 1)
                ->where('generations.total', 26)->where('generations.data.0.status', 'Sending'));
        $this->get(route('history', ['status' => 'Failed']))
            ->assertInertia(fn (Assert $page) => $page->has('generations.data', 1)
                ->where('generations.data.0.prompt', 'Rejected request'));
    }

    public function test_history_requires_authentication(): void
    {
        $this->get(route('history'))->assertRedirect(route('login'));
    }
}
