<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class CreditTopUpTest extends TestCase
{
    use RefreshDatabase;

    public function test_custom_top_ups_add_the_exact_amount_once_per_purchase_and_per_user(): void
    {
        $buyer = User::factory()->create();
        $other = User::factory()->create();
        $purchaseId = (string) Str::uuid();
        $purchase = ['purchase_id' => $purchaseId, 'amount_cents' => 725];

        $this->actingAs($buyer)->post('/usage/top-ups', $purchase)
            ->assertStatus(303)->assertRedirect(route('usage'));
        $this->assertBalance('12.25');

        $this->post('/usage/top-ups', $purchase)->assertStatus(303);
        $this->assertBalance('12.25');
        $this->postJson('/usage/top-ups', array_replace($purchase, ['amount_cents' => 900]))
            ->assertUnprocessable()->assertJsonValidationErrors('amount_cents');
        $this->assertBalance('12.25');

        $this->post('/usage/top-ups', ['purchase_id' => (string) Str::uuid(), 'amount_cents' => 500])->assertStatus(303);
        $this->assertBalance('17.25');

        $this->actingAs($other);
        $this->assertBalance('5.00');
        $this->post('/usage/top-ups', $purchase)->assertStatus(303);
        $this->assertBalance('12.25');

        $this->assertDatabaseCount('credit_top_ups', 3);
    }

    public function test_top_up_requires_an_authenticated_verified_user_and_valid_purchase_id(): void
    {
        $purchase = ['purchase_id' => (string) Str::uuid()];

        $this->post('/usage/top-ups', $purchase)->assertRedirect(route('login'));
        $this->actingAs(User::factory()->unverified()->create())
            ->post('/usage/top-ups', $purchase)->assertRedirect(route('verification.notice'));
        $this->actingAs(User::factory()->create())
            ->postJson('/usage/top-ups', ['purchase_id' => 'invalid'])
            ->assertUnprocessable()->assertJsonValidationErrors('purchase_id');

        foreach ([99, 50001, 100.5] as $invalidAmount) {
            $this->postJson('/usage/top-ups', $purchase + ['amount_cents' => $invalidAmount])
                ->assertUnprocessable()->assertJsonValidationErrors('amount_cents');
        }

        $this->assertDatabaseCount('credit_top_ups', 0);
    }

    private function assertBalance(string $available): void
    {
        $this->get(route('usage'))->assertInertia(fn (Assert $page) => $page
            ->where('creditBalance.available', $available)
            ->where('totalSpent', '0.00'));
    }
}
