<?php

namespace Tests\Feature;

use App\Actions\Pixelforge\RecordWebhook;
use App\Models\User;
use App\Services\GenerationCredits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\PixelforgePricing;
use Tests\TestCase;

class ReconcilePixelforgeGenerationsTest extends TestCase
{
    use RefreshDatabase;

    public static function terminalStates(): array
    {
        return [['succeeded', '0.46734375'], ['failed', '0.00']];
    }

    #[DataProvider('terminalStates')]
    public function test_missing_webhook_is_recovered_once(string $status, string $cost): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $generation = $owner->generations()->create([
            'prompt' => 'Cup', 'pixelforge_id' => 'gen_cup', 'credit_reservation_quarter_nanodollars' => 2000000000,
        ]);
        $active = ['id' => 'gen_cup', 'object' => 'generation', 'status' => 'processing'];
        $terminal = ['status' => $status] + $active + PixelforgePricing::billedUsage();
        Http::preventStrayRequests();
        Http::fake(['*/v1/generations/gen_cup' => Http::sequence()->push($active)->push($terminal)]);
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        Http::assertNothingSent();

        $this->travel(2)->minutes();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        config(['inertia.ssr.enabled' => false]);
        $this->actingAs($owner)->getJson(route('generations.show', $generation))->assertJsonPath('status', 'Processing')->assertJsonPath('delayed', true);
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        Http::assertSentCount(1);

        $this->travel(1)->minutes();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        app(RecordWebhook::class)->handle('evt_late', 'generation.processing', '{}', (object) $active);
        $this->travel(2)->minutes();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        Http::assertSentCount(2);
        Http::assertNotSent(fn (Request $request) => $request->method() !== 'GET');
        $this->get(route('history'))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('generations.data.0.status', ucfirst($status))->where('generations.data.0.actualCost', $cost)
            ->where('generations.data.0.delayed', false));
        $balance = app(GenerationCredits::class)->amounts($owner);
        $this->assertSame(0, $balance['reserved']);
        $this->assertSame(20000000000 - ($status === 'failed' ? 0 : 1869375000), $balance['available']);
    }

    public function test_rate_limits_pause_all_checks_and_invalid_snapshots_back_off(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        foreach (['gen_a', 'gen_b'] as $id) {
            $owner->generations()->create(['prompt' => 'Cup', 'pixelforge_id' => $id]);
        }
        Http::preventStrayRequests();
        Http::fake([
            '*/gen_a' => Http::sequence()->push([], 429, ['Retry-After' => '180'])->push(['id' => 'wrong']),
            '*/gen_b' => Http::response(['id' => 'gen_b', 'object' => 'generation', 'status' => 'failed']),
        ]);

        $this->travel(2)->minutes();
        $lock = Cache::lock('pixelforge:reconcile:lock', 120);
        $lock->get();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        Http::assertNothingSent();
        $lock->release();

        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        $this->travel(179)->seconds();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        Http::assertSentCount(1);
        $this->travel(1)->seconds();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        Http::assertSentCount(3);
        $this->assertDatabaseHas('generations', [
            'pixelforge_id' => 'gen_a', 'status_check_failures' => 2, 'next_status_check_at' => now()->addMinutes(2),
        ]);
        $this->assertDatabaseMissing('pixelforge_generation_states', ['id' => 'wrong']);
    }

    public function test_scheduler_recovers_missing_costs_for_a_succeeded_generation(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $generation = $owner->generations()->create([
            'prompt' => 'Cup', 'pixelforge_id' => 'gen_cup', 'credit_reservation_quarter_nanodollars' => 2000000000,
        ]);
        $snapshot = ['id' => 'gen_cup', 'object' => 'generation', 'status' => 'succeeded'];
        app(RecordWebhook::class)->handle('evt_success', 'generation.succeeded', '{}', (object) $snapshot);
        Http::preventStrayRequests();
        Http::fake(['*/gen_cup' => Http::response($snapshot + PixelforgePricing::billedUsage())]);

        $this->actingAs($owner)->getJson(route('generations.show', $generation))
            ->assertJsonPath('status', 'Succeeded')->assertJsonPath('actualCost', null);
        $this->assertSame(2000000000, app(GenerationCredits::class)->amounts($owner)['reserved']);

        $this->travel(1)->minute();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        $this->getJson(route('generations.show', $generation))
            ->assertJsonPath('status', 'Succeeded')->assertJsonPath('actualCost', '0.46734375');
        $this->assertSame(['available' => 18130625000, 'reserved' => 0], app(GenerationCredits::class)->amounts($owner));

        $this->travel(1)->minute();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        Http::assertSentCount(1);
    }

    public function test_polling_defers_an_incomplete_success_before_settling_once(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $generation = $owner->generations()->create([
            'prompt' => 'Cup', 'pixelforge_id' => 'gen_cup', 'credit_reservation_quarter_nanodollars' => 2000000000,
        ]);
        $snapshot = ['id' => 'gen_cup', 'object' => 'generation', 'status' => 'succeeded'];
        Http::preventStrayRequests();
        Http::fake(['*/gen_cup' => Http::sequence()
            ->push($snapshot, 200, ['Retry-After' => '90'])
            ->push($snapshot + PixelforgePricing::billedUsage())]);

        $this->travel(1)->minute();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        $this->assertDatabaseMissing('pixelforge_generation_states', ['id' => 'gen_cup']);
        $this->assertDatabaseHas('generations', [
            'id' => $generation->id, 'status_check_failures' => 1, 'next_status_check_at' => now()->addSeconds(90),
        ]);
        $this->assertSame(['available' => 18000000000, 'reserved' => 2000000000], app(GenerationCredits::class)->amounts($owner));

        $this->travel(90)->seconds();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        $this->actingAs($owner)->getJson(route('generations.show', $generation))
            ->assertJsonPath('status', 'Succeeded')->assertJsonPath('actualCost', '0.46734375');
        $this->assertSame(['available' => 18130625000, 'reserved' => 0], app(GenerationCredits::class)->amounts($owner));

        $this->travel(1)->minute();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        Http::assertSentCount(2);
    }
}
