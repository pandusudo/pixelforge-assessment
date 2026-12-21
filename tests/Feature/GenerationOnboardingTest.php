<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
        $this->assertOnboardingStep(0);
        $this->patchJson($url, ['step' => 2])->assertOk()->assertJsonPath('step', 0);
        $this->patchJson($url, ['step' => 1])->assertOk()->assertJsonPath('step', 1);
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
        $this->patchJson($url, ['step' => 0])->assertUnprocessable();
        $this->patchJson($url, ['step' => 1])->assertOk()->assertJsonPath('step', null);
        $this->patchJson($url, ['step' => 2])->assertOk()->assertJsonPath('step', null);
    }

    public function test_users_can_skip_from_the_welcome_dialog(): void
    {
        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);
        $this->actingAs(User::factory()->create(['onboarding_step' => 0]));

        $this->assertOnboardingStep(0);
        $this->patchJson(route('generate.onboarding.update'), ['step' => null])
            ->assertOk()->assertJsonPath('step', null);
        $this->assertOnboardingStep(null);
    }

    public function test_checklist_records_visits_and_requires_an_owned_success_for_history(): void
    {
        Http::fake([PixelforgePricing::URL => Http::response(PixelforgePricing::payload())]);
        $user = User::factory()->create(['onboarding_step' => 2]);
        $other = User::factory()->create();
        $this->actingAs($user);

        foreach (['other-success' => 'succeeded', 'failed' => 'failed', 'queued' => 'queued'] as $id => $status) {
            ($id === 'other-success' ? $other : $user)->generations()->create([
                'pixelforge_id' => $id,
                'prompt' => 'Test image',
            ]);
            DB::table('pixelforge_generation_states')->insert([
                'id' => $id,
                'status' => $status,
                'snapshot' => '{}',
                'updated_at' => now(),
            ]);
        }

        $usage = route('generate.onboarding.tasks.update', 'usage');
        $history = route('generate.onboarding.tasks.update', 'history');
        $this->get(route('usage'))->assertOk();
        $this->assertNull($user->fresh()->onboarding_usage_at);
        $this->patchJson($usage)->assertOk()->assertJsonPath('completed', true)->assertJsonPath('recorded', true);
        $this->patchJson($usage)->assertOk()->assertJsonPath('completed', true)->assertJsonPath('recorded', false);
        $this->patchJson($history)->assertOk()->assertJsonPath('completed', false);
        $this->get(route('generate'))->assertInertia(fn (Assert $page) => $page
            ->where('onboardingChecklist', ['generation' => false, 'usage' => true, 'history' => false]));

        DB::table('pixelforge_generation_states')->where('id', 'queued')->update(['status' => 'succeeded']);
        $this->patchJson($history)->assertOk()->assertJsonPath('completed', true);
        $this->get(route('generate'))->assertInertia(fn (Assert $page) => $page
            ->where('onboardingChecklist', ['generation' => true, 'usage' => true, 'history' => true]));

        $this->patchJson(route('generate.onboarding.update'), ['step' => null])->assertOk();
        $this->get(route('generate'))->assertInertia(fn (Assert $page) => $page
            ->where('onboardingChecklist', null));
    }

    public function test_getting_started_closes_when_remaining_tasks_are_skipped_or_visited(): void
    {
        $user = User::factory()->create(['onboarding_step' => 0]);
        $this->actingAs($user);

        $this->get(route('getting-started'))->assertInertia(fn (Assert $page) => $page
            ->component('GettingStarted')
            ->where('credit', '5.00')
            ->where('gettingStartedOpen', true));

        $this->patchJson(route('generate.onboarding.tasks.update', 'history'))
            ->assertJsonPath('completed', false);
        $this->patch(route('getting-started.skip', 'generation'))->assertRedirect(route('getting-started'));
        $this->get(route('getting-started'))->assertInertia(fn (Assert $page) => $page
            ->where('tasks.generation', 'skipped'));
        $this->patch(route('getting-started.skip', 'usage'))->assertRedirect(route('getting-started'));
        $this->get(route('history'))->assertInertia(fn (Assert $page) => $page
            ->where('recordOnboardingVisit', true)
            ->has('generations.data', 0));
        $this->patchJson(route('generate.onboarding.tasks.update', 'history'))
            ->assertJsonPath('completed', true)
            ->assertJsonPath('recorded', true)
            ->assertJsonPath('gettingStartedOpen', false);
        $this->patchJson(route('generate.onboarding.tasks.update', 'history'))
            ->assertJsonPath('recorded', false);
        $this->get(route('history'))->assertInertia(fn (Assert $page) => $page
            ->where('recordOnboardingVisit', false));
        $this->get(route('getting-started'))->assertRedirect(route('generate'));
    }

    public function test_usage_visit_can_finish_onboarding_and_only_offer_the_guide_once(): void
    {
        $user = User::factory()->create(['onboarding_step' => 1, 'onboarding_skipped_tasks' => 5]);
        $this->actingAs($user);

        $this->get(route('usage'))->assertInertia(fn (Assert $page) => $page->where('recordOnboardingVisit', true));
        $url = route('generate.onboarding.tasks.update', 'usage');
        $this->patchJson($url)->assertOk()->assertJsonPath('recorded', true)->assertJsonPath('gettingStartedOpen', false);
        $this->patchJson($url)->assertOk()->assertJsonPath('recorded', false);
        $this->get(route('usage'))->assertInertia(fn (Assert $page) => $page->where('recordOnboardingVisit', false));
    }

    private function assertOnboardingStep(?int $step): void
    {
        $this->get(route('generate'))->assertOk()->assertInertia(
            fn (Assert $page) => $page->where('onboardingStep', $step)
                ->where('onboardingCredit', $step === 0 ? '5.00' : null),
        );
    }
}
