<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\PixelforgePricing;
use Tests\TestCase;

class GenerateTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
    }

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('generate'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_generate()
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        Http::preventStrayRequests();
        Http::fake([PixelforgePricing::URL => Http::sequence()
            ->push(PixelforgePricing::payload())
            ->push(PixelforgePricing::payload('50.00'))]);

        $this->get(route('generate'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Generate')
            ->has('generations', 0)
            ->where('pricing.rates.output_tokens', 40000));
        $this->travel(4)->minutes();
        $this->get(route('generate'))->assertOk();
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $this->get(route('generate'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('pricing.rates.output_tokens', 50000));
        Http::assertSentCount(2);
    }

    public function test_generate_opens_with_all_active_and_four_most_recent_generations_owned_by_the_user(): void
    {
        $owner = User::factory()->create();
        $owner->generations()->create(['pixelforge_id' => 'gen_old', 'prompt' => 'Old prompt']);
        $latest = $owner->generations()->create(['pixelforge_id' => 'gen_latest', 'prompt' => 'Latest prompt']);
        $owner->generations()->create(['prompt' => 'Unconfirmed submission']);
        $private = User::factory()->create()->generations()->create(['pixelforge_id' => 'gen_private', 'prompt' => 'Private prompt']);
        foreach (range(1, 6) as $index) {
            $providerId = "gen_done_{$index}";
            $owner->generations()->create(['pixelforge_id' => $providerId, 'prompt' => "Result {$index}"]);
            DB::table('pixelforge_generation_states')->insert([
                'id' => $providerId,
                'status' => $index === 6 ? 'failed' : 'succeeded',
                'snapshot' => '{}',
                'updated_at' => now()->subMinutes($index === 1 ? 0 : $index),
            ]);
        }

        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);

        $this->actingAs($owner)->get(route('generate'))->assertInertia(fn (Assert $page) => $page
            ->has('generations', 6)
            ->where('generations.0.prompt', 'Result 6')
            ->where('generations.0.status', 'Failed')
            ->where('generations.3.prompt', 'Result 3')
            ->where('generations.4.id', $latest->id)
            ->where('generations.4.status', 'Queued')
            ->where('generations.5.prompt', 'Old prompt'));

        $current = $owner->generations()->where('pixelforge_id', 'gen_done_1')->firstOrFail();
        $this->get(route('generate'), ['X-Current-Generation' => (string) $current->id])
            ->assertInertia(fn (Assert $page) => $page
                ->has('generations', 7)
                ->where('generations.4.id', $current->id)
                ->where('generations.4.status', 'Succeeded'));

        $this->get(route('generate'), ['X-Current-Generation' => (string) $private->id])
            ->assertInertia(fn (Assert $page) => $page->has('generations', 6));
    }

    public function test_invalid_pricing_is_not_cached_and_the_form_remains_available(): void
    {
        $this->actingAs(User::factory()->create());
        Http::preventStrayRequests();
        Http::fake([PixelforgePricing::URL => Http::sequence()
            ->push(PixelforgePricing::payload('invalid'))
            ->push(PixelforgePricing::payload())]);

        $this->get(route('generate'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('pricing', null));
        $this->get(route('generate'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('pricing.rates.output_tokens', 40000));
        Http::assertSentCount(2);
    }
}
