<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
            ->where('latestGeneration', null)
            ->where('pricing.rates.output_tokens', 40000));
        $this->travel(4)->minutes();
        $this->get(route('generate'))->assertOk();
        Http::assertSentCount(1);

        $this->travel(2)->minutes();
        $this->get(route('generate'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('pricing.rates.output_tokens', 50000));
        Http::assertSentCount(2);
    }

    public function test_generate_opens_with_the_latest_accepted_generation_owned_by_the_user(): void
    {
        $owner = User::factory()->create();
        $owner->generations()->create(['pixelforge_id' => 'gen_old', 'prompt' => 'Old prompt']);
        $latest = $owner->generations()->create(['pixelforge_id' => 'gen_latest', 'prompt' => 'Latest prompt']);
        $owner->generations()->create(['prompt' => 'Unconfirmed submission']);
        User::factory()->create()->generations()->create(['pixelforge_id' => 'gen_private', 'prompt' => 'Private prompt']);
        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);

        $this->actingAs($owner)->get(route('generate'))->assertInertia(fn (Assert $page) => $page
            ->where('latestGeneration.id', $latest->id)
            ->where('latestGeneration.prompt', 'Latest prompt')
            ->where('latestGeneration.status', 'Queued'));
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
