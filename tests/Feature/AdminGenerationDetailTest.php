<?php

namespace Tests\Feature;

use App\Models\Generation;
use App\Models\User;
use App\Services\GenerationCredits;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Fixtures\PixelforgePricing;
use Tests\TestCase;

class AdminGenerationDetailTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['inertia.ssr.enabled' => false]);
    }

    public static function outcomes(): array
    {
        return [['succeeded', '0.46734375', 1_869_375_000], ['failed', '0.00', 0]];
    }

    #[DataProvider('outcomes')]
    public function test_checking_an_active_generation_settles_its_reservation_once(string $status, string $debit, int $spent): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $generation = $this->generation($owner, 'processing');
        $response = ['id' => 'gen_case', 'object' => 'generation', 'status' => $status] + PixelforgePricing::billedUsage();
        Http::preventStrayRequests();
        Http::fake(['*/v1/generations/gen_case' => Http::response($response)]);

        $detail = route('admin.generation-details.show', $generation);
        $check = route('admin.generation-details.refresh', $generation);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get($detail)->assertInertia(fn (Assert $page) => $page->component('admin/GenerationDetail')
            ->where('generation.owner.id', $owner->id)->where('generation.delayed', true)
            ->where('generation.canCheckStatus', true)->where('generation.creditsReserved', '0.50')
            ->where('generation.providerUpdatedAt', now()->subMinutes(3)->toIso8601String())
            ->missing('generation.prompt')->missing('generation.snapshot'));

        $this->post($check, ['providerId' => 'untrusted'])->assertStatus(303)->assertRedirect($detail);
        $this->post($check)->assertRedirect($detail);
        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) => $request->method() === 'GET' && str_ends_with($request->url(), '/gen_case'));

        $this->get($detail)->assertInertia(fn (Assert $page) => $page->where('generation.status', $status)
            ->where('generation.creditsReserved', '0.00')->where('generation.creditsUsed', $debit)
            ->where('generation.canCheckStatus', false));
        $this->assertSame(['available' => 20_000_000_000 - $spent, 'reserved' => 0], app(GenerationCredits::class)->amounts($owner));
    }

    public function test_a_late_active_snapshot_cannot_replace_a_terminal_status_and_recovery_preserves_existing_cost(): void
    {
        $this->freezeTime();
        $owner = User::factory()->create();
        $generation = $this->generation($owner, 'succeeded', actual: 100_000_000);
        $base = ['id' => 'gen_case', 'object' => 'generation'];
        Http::preventStrayRequests();
        Http::fake(['*/gen_case' => Http::sequence()
            ->push(['status' => 'processing'] + $base)
            ->push(['status' => 'succeeded'] + $base + PixelforgePricing::billedUsage())]);

        $check = route('admin.generation-details.refresh', $generation);
        $detail = route('admin.generation-details.show', $generation);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->post($check)->assertRedirect($detail);
        $this->get($detail)->assertInertia(fn (Assert $page) => $page
            ->where('generation.status', 'succeeded')->where('generation.providerCost', null)
            ->where('generation.creditsUsed', '0.025')->where('generation.missingCost', true));
        $this->post($check)->assertRedirect($detail);
        Http::assertSentCount(1);

        $this->travel(1)->minutes();
        $this->post($check)->assertRedirect($detail);
        $this->get($detail)->assertInertia(fn (Assert $page) => $page
            ->where('generation.creditsUsed', '0.025')->where('generation.providerCost', '0.373875')
            ->where('generation.missingCost', false));
        $this->assertSame(['available' => 19_900_000_000, 'reserved' => 0], app(GenerationCredits::class)->amounts($owner));
        Http::assertSentCount(2);
    }

    public function test_manual_and_scheduled_checks_share_the_lock_and_provider_cooldown(): void
    {
        $this->freezeTime();
        $generation = $this->generation(User::factory()->create(), 'queued');
        Http::preventStrayRequests();
        Http::fake(['*/gen_case' => Http::sequence()->push([], 429, ['Retry-After' => '180'])
            ->push(['id' => 'another-generation', 'object' => 'generation', 'status' => 'failed'])]);

        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $check = route('admin.generation-details.refresh', $generation);
        $lock = Cache::lock('pixelforge:reconcile:lock', 120);
        $this->assertTrue($lock->get());
        $this->post($check)->assertRedirect();
        Http::assertNothingSent();
        $lock->release();

        $this->post($check)->assertRedirect();
        $this->artisan('pixelforge:reconcile')->assertSuccessful();
        $this->post($check)->assertRedirect();
        Http::assertSentCount(1);

        $this->travel(3)->minutes();
        $this->post($check)->assertRedirect();
        Http::assertSentCount(2);
        $this->assertDatabaseHas('pixelforge_generation_states', ['id' => 'gen_case', 'status' => 'queued']);
        $this->assertDatabaseMissing('pixelforge_generation_states', ['id' => 'another-generation']);
    }

    public function test_only_verified_admins_can_check_and_review_without_a_provider_id_is_read_only(): void
    {
        $user = User::factory()->create();
        $active = $this->generation($user, 'processing');
        $review = $user->generations()->make(['submission_status' => 'review', 'prompt' => 'private']);
        $review->forceFill(['submission_error' => 'timeout'])->save();
        Http::fake();

        $endpoint = route('admin.generation-details.refresh', $active);
        $this->post($endpoint)->assertRedirect(route('login'));
        $this->actingAs($user)->post($endpoint)->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]))
            ->post($endpoint)->assertRedirect(route('verification.notice'));

        $detail = route('admin.generation-details.show', $review);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get($detail)
            ->assertInertia(fn (Assert $page) => $page->where('generation.status', 'review')
                ->where('generation.errorCode', 'timeout')->where('generation.providerUpdatedAt', null)
                ->where('generation.canCheckStatus', false));
        $this->post(route('admin.generation-details.refresh', $review))->assertRedirect($detail);
        Http::assertNothingSent();
    }

    public function test_failed_generation_detail_uses_the_provider_error_and_preserves_the_local_fallback(): void
    {
        $generation = $this->generation(User::factory()->create(), 'failed');
        $generation->forceFill(['submission_error' => 'timeout'])->save();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $detail = route('admin.generation-details.show', $generation);

        foreach ([['error' => ['code' => 'generation_failed']], []] as $snapshot) {
            DB::table('pixelforge_generation_states')->where('id', $generation->pixelforge_id)
                ->update(['snapshot' => json_encode((object) $snapshot, JSON_THROW_ON_ERROR)]);

            $this->get($detail)->assertInertia(fn (Assert $page) => $page
                ->where('generation.errorCode', $snapshot['error']['code'] ?? 'timeout')
                ->missing('generation.snapshot')
                ->missing('generation.failure_snapshot'));
        }
    }

    private function generation(User $owner, string $status, ?int $actual = null): Generation
    {
        $generation = $owner->generations()->make([
            'pixelforge_id' => 'gen_case', 'prompt' => 'private',
            'credit_reservation_quarter_nanodollars' => 2_000_000_000,
        ]);
        $generation->forceFill(['created_at' => now()->subMinutes(3)])->save();
        DB::table('pixelforge_generation_states')->insert([
            'id' => 'gen_case', 'status' => $status, 'snapshot' => '{}', 'updated_at' => now()->subMinutes(3),
            'actual_cost_quarter_nanodollars' => $actual,
        ]);

        return $generation;
    }
}
