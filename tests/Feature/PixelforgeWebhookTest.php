<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\PixelforgePricing;
use Tests\TestCase;

class PixelforgeWebhookTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.pixelforge.webhook_secret' => self::SECRET]);
        $this->freezeTime();
    }

    public function test_duplicate_deliveries_record_one_event_and_one_generation(): void
    {
        $user = User::factory()->create();
        $user->generations()->create(['pixelforge_id' => 'gen_example', 'prompt' => 'Test image']);

        $this->actingAs($user)->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->where('totalSpent', '0.00')
            ->where('billedCount', 0)
            ->has('charges.data', 0));

        $payload = $this->generation('evt_first', 'succeeded');

        $this->deliver($payload)->assertNoContent();
        $this->deliver($payload, now()->timestamp + 1)->assertNoContent();

        $this->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->component('Usage')
            ->where('totalSpent', '0.46734375')
            ->where('billedCount', 1)
            ->has('charges.data', 1)
            ->where('charges.data.0.actualCost', '0.46734375'));

        $this->assertDatabaseCount('pixelforge_webhook_events', 1);
        $this->assertDatabaseCount('pixelforge_generation_states', 1);
        $this->assertDatabaseHas('pixelforge_generation_states', [
            'id' => 'gen_example',
            'status' => 'succeeded',
            'provider_cost_nanodollars' => 373875000,
            'actual_cost_quarter_nanodollars' => 1869375000,
        ]);
    }

    public function test_terminal_snapshot_survives_late_processing_and_terminal_events(): void
    {
        $this->deliver($this->generation('evt_success', 'succeeded'))->assertNoContent();
        $this->deliver($this->generation('evt_processing', 'processing'))->assertNoContent();
        $this->deliver($this->generation('evt_failure', 'failed'))->assertNoContent();
        $this->deliver($this->generation('evt_changed', 'succeeded', [
            'rates' => PixelforgePricing::payload('80.00')['rates'],
        ]))->assertNoContent();

        $snapshot = json_decode(DB::table('pixelforge_generation_states')
            ->where('id', 'gen_example')->value('snapshot'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame('succeeded', $snapshot['status']);
        $this->assertSame('40.00', $snapshot['rates']['output_tokens']);
        $this->assertDatabaseHas('pixelforge_generation_states', [
            'id' => 'gen_example',
            'provider_cost_nanodollars' => 373875000,
            'actual_cost_quarter_nanodollars' => 1869375000,
        ]);
        $this->assertDatabaseCount('pixelforge_webhook_events', 4);
    }

    public function test_processing_advances_to_failed_even_without_a_local_generation(): void
    {
        $this->deliver($this->generation('evt_processing', 'processing'))->assertNoContent();
        $this->assertDatabaseHas('pixelforge_generation_states', [
            'id' => 'gen_example',
            'status' => 'processing',
            'provider_cost_nanodollars' => null,
            'actual_cost_quarter_nanodollars' => null,
        ]);
        $this->deliver($this->generation('evt_failure', 'failed'))->assertNoContent();
        $this->deliver($this->generation('evt_late', 'processing'))->assertNoContent();
        $this->deliver($this->generation('evt_success', 'succeeded'))->assertNoContent();

        $this->assertDatabaseHas('pixelforge_generation_states', [
            'id' => 'gen_example',
            'status' => 'failed',
            'provider_cost_nanodollars' => 0,
            'actual_cost_quarter_nanodollars' => 0,
        ]);
    }

    public function test_complete_success_can_fill_missing_costs(): void
    {
        $this->deliver($this->generation('evt_incomplete', 'succeeded', ['rates' => null]))->assertNoContent();
        $this->assertDatabaseHas('pixelforge_generation_states', [
            'id' => 'gen_example',
            'status' => 'succeeded',
            'provider_cost_nanodollars' => null,
            'actual_cost_quarter_nanodollars' => null,
        ]);

        $this->deliver($this->generation('evt_complete', 'succeeded'))->assertNoContent();
        $this->assertDatabaseHas('pixelforge_generation_states', [
            'id' => 'gen_example',
            'status' => 'succeeded',
            'provider_cost_nanodollars' => 373875000,
            'actual_cost_quarter_nanodollars' => 1869375000,
        ]);
    }

    public function test_ping_and_unknown_events_are_acknowledged_without_generation_state(): void
    {
        $this->deliver('{"id":"evt_ping","type":"ping"}')->assertNoContent();
        $this->deliver('{"id":"evt_future","type":"generation.future"}')->assertNoContent();

        $this->assertDatabaseCount('pixelforge_webhook_events', 2);
        $this->assertDatabaseCount('pixelforge_generation_states', 0);
    }

    public function test_invalid_signatures_and_timestamps_are_rejected(): void
    {
        $payload = $this->generation('evt_first', 'processing');
        $now = now()->timestamp;

        $this->deliver($payload, $now - 301)->assertBadRequest();
        $this->deliver($payload, $now + 301)->assertBadRequest();
        $this->deliver($payload, signature: $this->signature($payload.' ', $now))->assertBadRequest();
        $this->deliver($payload, signature: 't=invalid,v1=invalid')->assertBadRequest();
        $this->deliver($payload, signature: '')->assertBadRequest();

        $this->assertDatabaseCount('pixelforge_webhook_events', 0);
    }

    public function test_signed_malformed_events_are_rejected(): void
    {
        $this->deliver('{')->assertBadRequest();
        $this->deliver('{"type":"ping"}')->assertBadRequest();
        $this->deliver('{"id":"evt_first","type":"generation.failed"}')->assertBadRequest();
        $this->deliver(str_replace('"status":"failed"', '"status":"processing"',
            $this->generation('evt_first', 'failed')))->assertBadRequest();

        $this->assertDatabaseCount('pixelforge_webhook_events', 0);
    }

    public function test_unconfigured_receiver_asks_provider_to_retry(): void
    {
        config(['services.pixelforge.webhook_secret' => null]);

        $this->deliver('{"id":"evt_ping","type":"ping"}')->assertServiceUnavailable();

        $this->assertDatabaseCount('pixelforge_webhook_events', 0);
    }

    private function generation(string $eventId, string $status, array $overrides = []): string
    {
        return json_encode([
            'id' => $eventId,
            'type' => 'generation.'.$status,
            'data' => [
                'object' => array_replace([
                    'id' => 'gen_example',
                    'object' => 'generation',
                    'status' => $status,
                ] + ($status === 'succeeded' ? PixelforgePricing::billedUsage() : ['usage' => null]), $overrides),
            ],
        ], JSON_THROW_ON_ERROR);
    }

    private function deliver(string $payload, ?int $timestamp = null, ?string $signature = null): TestResponse
    {
        return $this->call('POST', '/webhooks/pixelforge', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_PIXELFORGE_SIGNATURE' => $signature ?? $this->signature($payload, $timestamp ?? now()->timestamp),
        ], content: $payload);
    }

    private function signature(string $payload, int $timestamp): string
    {
        $hash = hash_hmac('sha256', "{$timestamp}.{$payload}", self::SECRET);

        return "t={$timestamp},v1={$hash}";
    }
}
