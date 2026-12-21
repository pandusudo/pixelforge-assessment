<?php

namespace Tests\Feature;

use App\Actions\Pixelforge\SubmitGeneration;
use App\Jobs\CheckPixelforgeGeneration;
use App\Jobs\SendPixelforgeGeneration;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\PixelforgePricing;
use Tests\TestCase;

class SubmitGenerationTest extends TestCase
{
    use RefreshDatabase;

    private const MODERATION_URL = 'https://api.openai.com/v1/moderations';

    private const GENERATIONS_URL = 'https://pixelforge.promptedit.dev/v1/generations';

    private const SUBMISSION_ID = '17dcd53e-ab3b-40ac-94aa-923f4d67e661';

    private const WEBHOOK_SECRET = 'whsec_test';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.openai.key' => 'test-key',
            'services.pixelforge.key' => 'pf_test',
            'services.pixelforge.webhook_secret' => self::WEBHOOK_SECRET,
            'inertia.ssr.enabled' => false,
        ]);
        Http::preventStrayRequests();
        $this->actingAs(User::factory()->create());
    }

    public static function decisions(): array
    {
        return [
            'allowed' => [[], 202],
            'violence outside policy' => [['violence' => true], 202],
            'sexual' => [['sexual' => true], 422],
            'sexual minors' => [['sexual/minors' => true], 422],
            'hate' => [['hate' => true], 422],
            'threatening hate' => [['hate/threatening' => true], 422],
            'graphic violence' => [['violence/graphic' => true], 422],
            'malformed' => [['sexual' => null], 503],
        ];
    }

    #[DataProvider('decisions')]
    public function test_moderation_decisions(array $overrides, int $status): void
    {
        $categories = array_replace(array_fill_keys([
            'sexual', 'sexual/minors', 'hate', 'hate/threatening', 'violence/graphic',
        ], false), $overrides);

        $this->fakeModeration(Http::response([
            'results' => [['flagged' => true, 'categories' => $categories]],
        ]));

        $response = $this->postJson('/generate', $this->submission([
            'prompt' => '  Kucing hitam  ',
            'estimate' => ['minimum' => 14012, 'maximum' => 21838],
        ]))
            ->assertStatus($status);

        if ($status === 422) {
            $response->assertJsonValidationErrors('prompt');
        }

        $this->assertDatabaseCount('generations', $status === 202 ? 1 : 0);
        Http::assertSent(fn ($request) => $request->url() === self::MODERATION_URL
            && $request['model'] === 'omni-moderation-latest'
            && $request['input'] === 'Kucing hitam');
    }

    public function test_model_and_blocked_categories_can_be_configured(): void
    {
        config([
            'services.openai.moderation_model' => 'configured-model',
            'services.openai.blocked_categories' => ['violence'],
        ]);

        $this->fakeModeration(Http::response([
            'results' => [['categories' => ['violence' => true]]],
        ]));

        $this->postJson('/generate', $this->submission())
            ->assertUnprocessable()->assertJsonValidationErrors('prompt');

        Http::assertSent(fn ($request) => $request->url() === self::MODERATION_URL && $request['model'] === 'configured-model');
    }

    public function test_invalid_input_is_rejected_before_moderation(): void
    {
        Http::fake();

        foreach (['  ', ['invalid'], str_repeat('é', 2001)] as $prompt) {
            $this->postJson('/generate', $this->submission(['prompt' => $prompt]))
                ->assertUnprocessable()->assertJsonValidationErrors('prompt');
        }

        Http::assertNothingSent();
    }

    public function test_missing_key_returns_service_unavailable(): void
    {
        config(['services.openai.key' => '']);
        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);

        $this->postJson('/generate', $this->submission())->assertStatus(503);

        Http::assertSentCount(1);
    }

    public function test_connection_failure_returns_service_unavailable(): void
    {
        $this->fakeModeration(fn () => throw new ConnectionException('Timed out'));

        $this->postJson('/generate', $this->submission())->assertStatus(503);
    }

    public function test_provider_error_returns_service_unavailable(): void
    {
        $this->fakeModeration(Http::response([], 429));

        $this->postJson('/generate', $this->submission())->assertStatus(503);
    }

    public function test_pricing_is_rechecked_before_moderation_including_on_confirmation(): void
    {
        Http::fake([
            PixelforgePricing::URL => Http::sequence()
                ->push(PixelforgePricing::payload('50.00'))
                ->push(PixelforgePricing::payload('60.00'))
                ->push(PixelforgePricing::payload('60.00')),
            self::MODERATION_URL => Http::response(['results' => [['categories' => array_fill_keys(
                config('services.openai.blocked_categories'),
                false,
            )]]]),
            self::GENERATIONS_URL => Http::response($this->snapshot(), 202),
        ]);

        $first = $this->postJson('/generate', $this->submission())
            ->assertConflict()
            ->assertJsonPath('pricing.rates.output_tokens', 50000)
            ->assertJsonPath('estimate', ['minimum' => 17506, 'maximum' => 25332]);
        Http::assertSentCount(1);

        $second = $this->postJson('/generate', $this->submission(['estimate' => $first->json('estimate')]))
            ->assertConflict()
            ->assertJsonPath('estimate', ['minimum' => 21006, 'maximum' => 28832]);
        Http::assertSentCount(2);

        $this->postJson('/generate', $this->submission(['estimate' => $second->json('estimate')]))
            ->assertAccepted();
        $this->get(route('generate'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('pricing.rates.output_tokens', 60000));
        Http::assertSentCount(5);
    }

    public function test_quote_uses_unicode_character_count_and_reference_tokens(): void
    {
        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);

        $this->postJson('/generate', $this->submission([
            'prompt' => str_repeat('🌅', 400),
            'size' => '1536x1024',
            'quality' => 'high',
            'reference_images' => ['https://example.com/a.png', 'https://example.com/b.png'],
            'estimate' => null,
        ]))->assertConflict()
            ->assertJsonPath('estimate', ['minimum' => 357781, 'maximum' => 467344]);
        Http::assertSentCount(1);
    }

    public function test_unavailable_live_pricing_blocks_moderation_even_with_cached_pricing(): void
    {
        Http::fake([PixelforgePricing::URL => Http::sequence()
            ->push(PixelforgePricing::payload())
            ->pushStatus(503)]);

        $this->get(route('generate'))->assertOk();
        $this->postJson('/generate', $this->submission())
            ->assertStatus(503)
            ->assertJsonPath('message', 'Pricing is unavailable. Try again shortly.');
        Http::assertSentCount(2);
    }

    public function test_missing_estimate_requires_confirmation_and_requests_are_throttled(): void
    {
        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);

        for ($attempt = 0; $attempt < 20; $attempt++) {
            $this->postJson('/generate', $this->submission(['estimate' => null]))
                ->assertConflict()
                ->assertJsonPath('estimate', ['minimum' => 14006, 'maximum' => 21832]);
        }

        $this->postJson('/generate', $this->submission())->assertTooManyRequests();
        Http::assertSentCount(20);
    }

    public function test_estimate_and_reference_urls_are_validated_before_fetching_pricing(): void
    {
        Http::fake();

        $this->postJson('/generate', $this->submission([
            'size' => 'invalid',
            'quality' => 'invalid',
            'reference_images' => ['ftp://example.com/image.png'],
            'estimate' => [],
        ]))->assertUnprocessable()->assertJsonValidationErrors(['size', 'quality', 'reference_images.0', 'estimate']);

        Http::assertNothingSent();
    }

    public function test_accepted_generation_stores_the_estimate_and_reuses_the_submission(): void
    {
        $reference = 'https://example.com/guide.png';
        $submission = $this->submission([
            'reference_images' => [$reference],
            'estimate' => ['minimum' => 23568, 'maximum' => 31394],
        ]);
        $this->fakeSubmit(Http::response($this->snapshot(), 202));

        $accepted = $this->postJson('/generate', $submission)->assertAccepted()
            ->assertJsonPath('history_url', '/history')
            ->assertJsonPath('generation.status', 'Queued')
            ->assertJsonPath('generation.estimate.minimum', '0.023568')
            ->assertJsonPath('generation.actualCost', null);
        $id = $accepted->json('id');
        $this->assertDatabaseHas('generations', [
            'id' => $id,
            'user_id' => auth()->id(),
            'submission_id' => self::SUBMISSION_ID,
            'pixelforge_id' => 'gen_example',
            'estimate_minimum_microdollars' => 23568,
            'estimate_maximum_microdollars' => 31394,
        ]);
        $this->assertDatabaseHas('pixelforge_generation_states', [
            'id' => 'gen_example',
            'status' => 'queued',
            'provider_cost_nanodollars' => null,
            'actual_cost_quarter_nanodollars' => null,
        ]);

        Http::assertSent(fn (Request $request) => $request->url() === self::GENERATIONS_URL
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer pf_test')
            && $request->hasHeader('Idempotency-Key', self::SUBMISSION_ID)
            && $request->data() === [
                'prompt' => 'Kucing',
                'size' => '1024x1024',
                'quality' => 'low',
                'reference_images' => [$reference],
                'metadata' => ['submission_id' => self::SUBMISSION_ID],
            ]);

        $this->postJson('/generate', $submission)->assertAccepted()->assertJsonPath('id', $id);
        $this->postJson('/generate', array_replace($submission, ['prompt' => 'Different']))->assertConflict();
        $this->actingAs(User::factory()->create())->postJson('/generate', $submission)
            ->assertConflict()->assertJsonMissingPath('id');
        $this->assertDatabaseCount('generations', 1);
        Http::assertSentCount(3);
    }

    public function test_an_admin_credit_grant_can_fund_a_generation_reservation(): void
    {
        $recipient = User::factory()->create(['credit_grant_quarter_nanodollars' => 0]);
        $admin = User::factory()->create(['is_admin' => true]);
        $this->fakeSubmit(Http::response($this->snapshot(), 202));

        $this->actingAs($recipient)->postJson('/generate', $this->submission())
            ->assertUnprocessable()->assertJsonPath('code', 'insufficient_credit');
        $this->actingAs($admin)->post(route('admin.users.credit-grants.store', $recipient), [
            'request_id' => (string) Str::uuid(), 'amount_cents' => 3, 'reason' => 'Test generation compensation',
        ])->assertStatus(303);
        $this->actingAs($recipient)->postJson('/generate', $this->submission())->assertAccepted();
        $this->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.available', '0.008168')->where('creditBalance.reserved', '0.021832'));
        $this->assertDatabaseCount('generations', 1);
    }

    public function test_only_one_submission_can_use_the_remaining_credit(): void
    {
        DB::table('users')->update(['credit_grant_quarter_nanodollars' => 21832 * 4000]);

        $this->fakeSubmit(function () {
            $this->postJson('/generate', $this->submission([
                'submission_id' => 'dc82d15a-0c1f-4cb6-a9d8-233cf421b344',
            ]))->assertUnprocessable()
                ->assertJsonPath('code', 'insufficient_credit')
                ->assertJsonPath('creditBalance.available', '0.00')
                ->assertJsonPath('creditBalance.reserved', '0.021832');

            return Http::response($this->snapshot(), 202);
        });

        $this->postJson('/generate', $this->submission())->assertAccepted();
        $this->assertDatabaseCount('generations', 1);
    }

    public function test_credit_reservation_covers_the_unrounded_upper_estimate(): void
    {
        DB::table('users')->update(['credit_grant_quarter_nanodollars' => 21831 * 4000]);
        $this->fakeSubmit(Http::response($this->snapshot(), 202));

        $this->postJson('/generate', $this->submission())->assertUnprocessable()
            ->assertJsonPath('code', 'insufficient_credit');

        $this->assertDatabaseCount('generations', 0);
        Http::assertNotSent(fn (Request $request) => $request->url() === self::GENERATIONS_URL);
    }

    public function test_failed_generation_releases_all_reserved_credit(): void
    {
        $this->fakeSubmit(Http::response($this->snapshot('failed'), 202));

        $this->postJson('/generate', $this->submission())->assertAccepted();
        $this->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.available', '5.00')
            ->where('creditBalance.reserved', '0.00')
            ->where('totalSpent', '0.00'));
    }

    public function test_scheduler_recovers_a_pending_submission_with_no_queued_job(): void
    {
        config(['queue.default' => 'database']);
        $this->fakeSubmit(Http::response($this->snapshot(), 202));

        $response = $this->postJson('/generate', $this->submission())->assertAccepted()
            ->assertJsonPath('generation.status', 'Sending');
        Http::assertSentCount(2);
        $this->assertDatabaseCount('jobs', 1);
        DB::table('jobs')->delete();

        $this->artisan('pixelforge:dispatch-submissions')->assertSuccessful();
        $this->artisan('queue:work', ['--once' => true])->assertSuccessful();
        $this->getJson('/generations/'.$response->json('id'))->assertJsonPath('status', 'Queued');
        Http::assertSentCount(3);
    }

    public function test_cloud_retries_beyond_the_queue_delay_limit_remain_due_for_recovery(): void
    {
        $this->freezeTime();
        config(['queue.default' => 'cloud']);
        Queue::fake();
        $this->fakeSubmit(Http::sequence()
            ->push(['error' => ['code' => 'rate_limit_exceeded']], 429, ['Retry-After' => '901'])
            ->push($this->snapshot(), 202));

        $response = $this->postJson('/generate', $this->submission())->assertAccepted();
        $id = $response->json('id');
        $submit = app(SubmitGeneration::class);
        $submit->handle($id);
        Queue::assertPushed(SendPixelforgeGeneration::class, 1);
        $this->assertDatabaseHas('generations', ['id' => $id, 'retry_at' => now()->addSeconds(901)]);

        $this->artisan('pixelforge:recover')->assertSuccessful();
        Queue::assertPushed(SendPixelforgeGeneration::class, 1);

        $this->travel(901)->seconds();
        $this->artisan('pixelforge:recover')->assertSuccessful();
        Queue::assertPushed(SendPixelforgeGeneration::class, 2);
        $submit->handle($id);
        Queue::assertPushed(CheckPixelforgeGeneration::class, fn ($job) => $job->generationId === $id
            && $job->delay->getTimestamp() === now()->addMinute()->getTimestamp());
    }

    public function test_retry_after_timeout_replays_the_same_provider_request(): void
    {
        $requests = [];
        $this->fakeSubmit(function (Request $request) use (&$requests) {
            $requests[] = [$request->header('Idempotency-Key'), $request->data()];
            if (count($requests) === 1) {
                throw new ConnectionException('Timed out after sending request');
            }

            return Http::response($this->snapshot('succeeded') + PixelforgePricing::billedUsage(), 202, [
                'Idempotent-Replayed' => 'true',
            ]);
        });

        $this->postJson('/generate', $this->submission())->assertAccepted()->assertJsonPath('generation.status', 'Sending');
        $this->assertDatabaseHas('generations', [
            'submission_id' => self::SUBMISSION_ID,
            'pixelforge_id' => null,
            'credit_reservation_quarter_nanodollars' => 21832 * 4000,
        ]);
        $this->travel(5)->seconds();
        $this->artisan('pixelforge:dispatch-submissions')->assertSuccessful();
        $this->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.available', '4.53265625')
            ->where('creditBalance.reserved', '0.00'));
        $this->assertDatabaseCount('generations', 1);
        $this->assertCount(2, $requests);
        $this->assertSame([self::SUBMISSION_ID], $requests[0][0]);
        $this->assertSame($requests[0], $requests[1]);
        $this->assertDatabaseHas('pixelforge_generation_states', [
            'id' => 'gen_example',
            'status' => 'succeeded',
            'provider_cost_nanodollars' => 373875000,
            'actual_cost_quarter_nanodollars' => 1869375000,
        ]);
        Http::assertSentCount(3); // Only the first request runs pricing and moderation.
    }

    public function test_early_signed_webhook_links_submission_and_wins_over_queued_response(): void
    {
        $result = $this->snapshot('succeeded') + [
            'image_url' => 'https://pixelforge.promptedit.dev/images/gen_example.png',
            'image_url_expires_at' => now()->addDay()->toISOString(),
        ] + PixelforgePricing::billedUsage();
        $this->fakeSubmit(function () use ($result) {
            $event = json_encode([
                'id' => 'evt_early',
                'type' => 'generation.succeeded',
                'data' => ['object' => $result],
            ], JSON_THROW_ON_ERROR);
            $timestamp = now()->getTimestamp();
            $signature = hash_hmac('sha256', "$timestamp.$event", self::WEBHOOK_SECRET);

            for ($i = 0; $i < 2; $i++) {
                $this->call('POST', '/webhooks/pixelforge', server: [
                    'CONTENT_TYPE' => 'application/json',
                    'HTTP_PIXELFORGE_SIGNATURE' => "t=$timestamp,v1=$signature",
                ], content: $event)->assertNoContent();
            }
            $this->assertDatabaseHas('generations', ['submission_id' => self::SUBMISSION_ID, 'pixelforge_id' => 'gen_example']);

            return Http::response($this->snapshot(), 202);
        }, Http::response(PixelforgePricing::payload('50.00')));

        $this->postJson('/generate', $this->submission([
            'estimate' => ['minimum' => 17506, 'maximum' => 25332],
        ]))->assertAccepted()
            ->assertJsonPath('generation.status', 'Succeeded')
            ->assertJsonPath('generation.imageUrl', $result['image_url'])
            ->assertJsonPath('generation.actualCost', '0.46734375');
        $this->assertDatabaseCount('pixelforge_webhook_events', 1);
        $state = DB::table('pixelforge_generation_states')->where('id', 'gen_example')->first();
        $this->assertSame('succeeded', $state->status);
        $this->assertSame($result, json_decode($state->snapshot, true, flags: JSON_THROW_ON_ERROR));
        $this->assertSame(373875000, $state->provider_cost_nanodollars);
        $this->assertSame(1869375000, $state->actual_cost_quarter_nanodollars);
    }

    public static function providerRejections(): array
    {
        return [
            'request limit' => ['rate_limit_exceeded', 429, true],
            'concurrency limit' => ['concurrency_limit_exceeded', 429, true],
            'overload' => ['overloaded', 503, true],
            'daily limit' => ['daily_limit_exceeded', 429, false],
            'validation error' => ['validation_failed', 422, false],
        ];
    }

    #[DataProvider('providerRejections')]
    public function test_provider_rejections_are_recorded_in_history(string $code, int $providerStatus, bool $retry): void
    {
        $this->freezeTime();
        $this->fakeSubmit(Http::response(['error' => ['code' => $code]], $providerStatus, ['Retry-After' => '9']));

        $response = $this->postJson('/generate', $this->submission())
            ->assertAccepted()->assertJsonPath('generation.status', $retry ? 'Sending' : 'Failed');
        $this->getJson('/generations/'.$response->json('id'))->assertOk()
            ->assertJsonPath('status', $retry ? 'Sending' : 'Failed');
        $this->assertDatabaseHas('generations', [
            'submission_id' => self::SUBMISSION_ID,
            'pixelforge_id' => null,
            'submission_error' => $code,
            'retry_at' => $retry ? now()->addSeconds(9)->toDateTimeString() : null,
            'credit_reservation_quarter_nanodollars' => $retry ? 21832 * 4000 : null,
        ]);
        $this->assertDatabaseCount('pixelforge_generation_states', 0);
        Http::assertSentCount(3);
    }

    public function test_ambiguous_submission_stops_after_five_attempts_and_can_be_replayed_by_an_operator(): void
    {
        $calls = 0;
        $this->fakeSubmit(function () use (&$calls) {
            if (++$calls <= 5) {
                throw new ConnectionException('Timed out');
            }

            return Http::response($this->snapshot(), 202);
        });

        $response = $this->postJson('/generate', $this->submission())->assertAccepted();
        foreach ([5, 15, 45, 120] as $delay) {
            $this->travel($delay)->seconds();
            $this->artisan('pixelforge:dispatch-submissions')->assertSuccessful();
        }
        $this->assertSame(5, $calls);
        $this->getJson('/generations/'.$response->json('id'))->assertJsonPath('status', 'Review');
        $this->assertDatabaseHas('generations', ['credit_reservation_quarter_nanodollars' => 21832 * 4000]);

        $this->artisan('pixelforge:retry-submission', ['submission_id' => self::SUBMISSION_ID])->assertSuccessful();
        $this->getJson('/generations/'.$response->json('id'))->assertJsonPath('status', 'Queued');
        $this->assertDatabaseCount('generations', 1);
    }

    private function submission(array $overrides = []): array
    {
        return array_replace([
            'prompt' => 'Kucing',
            'submission_id' => self::SUBMISSION_ID,
            'size' => '1024x1024',
            'quality' => 'low',
            'reference_images' => [],
            'estimate' => ['minimum' => 14006, 'maximum' => 21832],
        ], $overrides);
    }

    private function fakeModeration(mixed $response): void
    {
        Http::fake([
            PixelforgePricing::URL => Http::response(PixelforgePricing::payload()),
            self::MODERATION_URL => $response,
            self::GENERATIONS_URL => Http::response($this->snapshot(), 202),
        ]);
    }

    private function fakeSubmit(mixed $response, mixed $pricing = null): void
    {
        Http::fake([
            PixelforgePricing::URL => $pricing ?? Http::response(PixelforgePricing::payload()),
            self::MODERATION_URL => Http::response(['results' => [['categories' => array_fill_keys(
                config('services.openai.blocked_categories'),
                false,
            )]]]),
            self::GENERATIONS_URL => $response,
        ]);
    }

    private function snapshot(string $status = 'queued'): array
    {
        return [
            'id' => 'gen_example',
            'object' => 'generation',
            'status' => $status,
            'metadata' => ['submission_id' => self::SUBMISSION_ID],
        ];
    }
}
