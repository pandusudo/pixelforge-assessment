<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\GenerationCredits;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminCreditGrantTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_grant_updates_available_credit_and_activity_without_becoming_a_top_up(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-14 12:00:00', 'UTC'));
        $admin = User::factory()->create(['is_admin' => true, 'name' => 'Finance Reviewer']);
        $recipient = User::factory()->create();
        $recipient->generations()->create([
            'prompt' => 'Private prompt', 'submission_status' => 'sending',
            'credit_reservation_quarter_nanodollars' => 100 * GenerationCredits::UNITS_PER_CENT,
        ]);
        DB::table('credit_top_ups')->insert([
            'user_id' => $recipient->id, 'purchase_id' => (string) Str::uuid(),
            'amount_quarter_nanodollars' => 200 * GenerationCredits::UNITS_PER_CENT,
            'created_at' => now()->subMinute(),
        ]);

        $grant = $this->payload(725);
        $detail = route('admin.users.show', $recipient);
        $this->actingAs($admin)->post(route('admin.users.credit-grants.store', $recipient), $grant + ['user_id' => $admin->id])
            ->assertStatus(303)->assertRedirect($detail);

        $this->assertDatabaseHas('admin_credit_grants', [
            'request_id' => $grant['request_id'], 'recipient_user_id' => $recipient->id,
            'admin_user_id' => $admin->id, 'amount_quarter_nanodollars' => 725 * GenerationCredits::UNITS_PER_CENT,
            'reason' => $grant['reason'],
        ]);
        $this->get($detail)->assertInertia(fn (Assert $page) => $page
            ->where('balance.available', '13.25')->where('balance.reserved', '1.00')
            ->where('creditGrantLimits.maxCents', 1000)->where('creditGrantLimits.dailyMaxCents', 5000)
            ->where('creditActivity.total', 3)->where('creditActivity.data.0.kind', 'admin-grant')
            ->where('creditActivity.data.0.amount', '7.25')->where('creditActivity.data.0.reason', $grant['reason'])
            ->where('creditActivity.data.0.adminName', 'Finance Reviewer')->where('creditActivity.data.0.adminId', $admin->id));

        $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('metrics.demoTopUps', '2.00')->where('metrics.creditsUsed', '0.00'));
        $csv = $this->get(route('admin.finance.export', ['period' => 7]))->streamedContent();
        $this->assertStringContainsString('2026-12-14,0.00,0.00,0.00,2.00,0', $csv);
        $this->assertDatabaseCount('credit_top_ups', 1);
        $this->actingAs($recipient)->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.available', '13.25')->where('creditBalance.reserved', '1.00'));
    }

    public function test_a_request_can_be_retried_but_cannot_be_reused_with_different_details(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $otherAdmin = User::factory()->create(['is_admin' => true]);
        $recipient = User::factory()->create();
        $otherRecipient = User::factory()->create();
        $grant = $this->payload(1000);
        $endpoint = route('admin.users.credit-grants.store', $recipient);

        $this->actingAs($admin)->post($endpoint, $grant)->assertStatus(303);
        config(['credits.admin_grants.max_cents' => 100, 'credits.admin_grants.daily_max_cents' => 100]);
        $this->post($endpoint, array_replace($grant, ['request_id' => strtoupper($grant['request_id'])]))->assertStatus(303);

        foreach (['amount_cents' => 20, 'reason' => 'Changed reason'] as $field => $value) {
            $this->postJson($endpoint, array_replace($grant, [$field => $value]))
                ->assertUnprocessable()->assertJsonValidationErrors('request_id');
        }
        $this->postJson(route('admin.users.credit-grants.store', $otherRecipient), $grant)
            ->assertUnprocessable()->assertJsonValidationErrors('request_id');
        $this->actingAs($otherAdmin)->postJson($endpoint, $grant)->assertUnprocessable()->assertJsonValidationErrors('request_id');
        $this->assertDatabaseCount('admin_credit_grants', 1);
        $this->assertSame(1500 * GenerationCredits::UNITS_PER_CENT, app(GenerationCredits::class)->amounts($recipient)['available']);
    }

    public function test_the_daily_limit_is_per_operator_across_recipients_and_restarts_at_utc_midnight(): void
    {
        config(['credits.admin_grants.daily_max_cents' => 1200]);
        $this->travelTo(CarbonImmutable::parse('2026-12-14 23:59:00', 'UTC'));
        $admin = User::factory()->create(['is_admin' => true]);
        $otherAdmin = User::factory()->create(['is_admin' => true]);
        $first = User::factory()->create();
        $second = User::factory()->create();
        $endpoint = route('admin.users.credit-grants.store', $second);

        $this->actingAs($admin)->post(route('admin.users.credit-grants.store', $first), $this->payload(1000))->assertStatus(303);
        $this->postJson($endpoint, $this->payload(201))->assertUnprocessable()->assertJsonValidationErrors('amount_cents');
        $first->delete();
        $this->postJson($endpoint, $this->payload(201))->assertUnprocessable()->assertJsonValidationErrors('amount_cents');
        $this->post($endpoint, $this->payload(200))->assertStatus(303);
        $this->postJson($endpoint, $this->payload(1))->assertUnprocessable()->assertJsonValidationErrors('amount_cents');

        $this->actingAs($otherAdmin)->post($endpoint, $this->payload(1000))->assertStatus(303);
        $this->travel(1)->minutes();
        $this->actingAs($admin)->post($endpoint, $this->payload(1000))->assertStatus(303);
        $this->assertDatabaseCount('admin_credit_grants', 4);
    }

    public function test_only_verified_admins_can_grant_and_input_must_be_valid(): void
    {
        $recipient = User::factory()->create();
        $endpoint = route('admin.users.credit-grants.store', $recipient);
        $grant = $this->payload(1000);

        $this->post($endpoint, $grant)->assertRedirect(route('login'));
        $this->actingAs($recipient)->post($endpoint, $grant)->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]))
            ->post($endpoint, $grant)->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create(['is_admin' => true]));

        foreach ([0, -1, 1001, 1.5, PHP_INT_MAX] as $amount) {
            $this->postJson($endpoint, $this->payload($amount))->assertUnprocessable()->assertJsonValidationErrors('amount_cents');
        }
        foreach (['   ', str_repeat('x', 251)] as $reason) {
            $this->postJson($endpoint, array_replace($grant, ['reason' => $reason]))->assertUnprocessable()->assertJsonValidationErrors('reason');
        }
        $this->postJson($endpoint, array_replace($grant, ['request_id' => 'invalid']))->assertUnprocessable()->assertJsonValidationErrors('request_id');
        $this->assertDatabaseCount('admin_credit_grants', 0);
    }

    /** @return array{request_id: string, amount_cents: int|float, reason: string} */
    private function payload(int|float $cents): array
    {
        return ['request_id' => (string) Str::uuid(), 'amount_cents' => $cents, 'reason' => 'Generation incident compensation'];
    }
}
