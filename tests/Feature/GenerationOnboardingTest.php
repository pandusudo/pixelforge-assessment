<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Fixtures\PixelforgePricing;
use Tests\TestCase;

class GenerationOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_registered_users_resume_onboarding_until_they_dismiss_it(): void
    {
        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);

        $this->post(route('register.store'), [
            'name' => 'New User',
            'email' => 'onboarding@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertRedirect();

        $url = route('generate.onboarding.update');
        $this->get(route('generate'))->assertRedirect(route('verification.notice'));
        $this->patchJson($url, ['step' => 2])->assertForbidden();

        $user = User::query()->where('email', 'onboarding@example.com')->firstOrFail();
        $user->markEmailAsVerified();
        $this->actingAs($user);
        $this->assertOnboardingStep(1);
        $this->patchJson($url, ['step' => 2])->assertOk()->assertJsonPath('step', 2);
        $this->assertOnboardingStep(2);
        $this->patchJson($url, ['step' => 3])->assertOk()->assertJsonPath('step', 3);
        $this->patchJson($url, ['step' => 2])->assertOk()->assertJsonPath('step', 3);
        $this->assertOnboardingStep(3);
        $this->patchJson($url, ['step' => null])->assertOk()->assertJsonPath('step', null);
        $this->patchJson($url, ['step' => 3])->assertOk()->assertJsonPath('step', null);
        $this->assertOnboardingStep(null);
    }

    public function test_existing_accounts_cannot_start_onboarding(): void
    {
        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);
        $url = route('generate.onboarding.update');
        $this->patchJson($url, ['step' => 2])->assertUnauthorized();

        $this->actingAs(User::factory()->create());
        $this->assertOnboardingStep(null);
        $this->patchJson($url, ['step' => 1])->assertUnprocessable();
        $this->patchJson($url, ['step' => 2])->assertOk()->assertJsonPath('step', null);
    }

    private function assertOnboardingStep(?int $step): void
    {
        $this->get(route('generate'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('onboardingStep', $step),
        );
    }
}
