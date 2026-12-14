<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_guest_can_sign_in_and_continue_to_the_admin_dashboard(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);

        $this->get('/admin')->assertRedirect(route('login'));
        $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('admin.dashboard'));
        $this->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/Dashboard')
            ->missing('auth.user.is_admin'));
    }

    public function test_a_regular_user_cannot_open_the_admin_dashboard(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create())->get('/admin')->assertForbidden();
    }

    public function test_an_admin_must_verify_their_email(): void
    {
        $admin = User::factory()->unverified()->create(['is_admin' => true]);

        $this->actingAs($admin)->get('/admin')->assertRedirect(route('verification.notice'));
    }

    public function test_a_verified_admin_can_grant_access_to_the_selected_user(): void
    {
        Log::spy();
        $admin = User::factory()->create(['is_admin' => true]);
        $target = User::factory()->create();
        $other = User::factory()->create();
        $endpoint = route('admin.users.admin-access.grant', $target);
        $detail = route('admin.users.show', $target);

        $this->actingAs($admin)->get($detail)->assertInertia(fn (Assert $page) => $page->where('account.isAdmin', false));
        $this->post($endpoint, ['user_id' => $other->id])->assertStatus(303)->assertRedirect($detail);
        $this->post($endpoint)->assertRedirect($detail);
        $this->assertTrue($target->refresh()->is_admin);
        $this->assertFalse($other->refresh()->is_admin);
        $this->get($detail)->assertInertia(fn (Assert $page) => $page->where('account.isAdmin', true));

        Log::shouldHaveReceived('notice')->once()->with('Admin access granted.', [
            'actor_user_id' => $admin->id,
            'target_user_id' => $target->id,
        ]);
        $this->actingAs($target)->get('/admin')->assertOk();
    }

    public function test_granting_access_still_requires_the_recipient_to_verify_their_email(): void
    {
        $admin = User::factory()->create(['is_admin' => true]);
        $target = User::factory()->unverified()->create();

        $this->actingAs($admin)->post(route('admin.users.admin-access.grant', $target))
            ->assertRedirect(route('admin.users.show', $target));
        $this->assertTrue($target->refresh()->is_admin);
        $this->actingAs($target)->get('/admin')->assertRedirect(route('verification.notice'));
    }

    public function test_the_web_endpoint_rejects_grants_from_unauthorized_accounts(): void
    {
        $target = User::factory()->create();
        $endpoint = route('admin.users.admin-access.grant', $target);

        $this->post($endpoint)->assertRedirect(route('login'));
        $this->actingAs($target)->post($endpoint)->assertForbidden();
        $this->actingAs(User::factory()->unverified()->create(['is_admin' => true]))->post($endpoint)
            ->assertRedirect(route('verification.notice'));

        $this->assertFalse($target->refresh()->is_admin);
    }

    public function test_the_command_grants_and_revokes_access_for_an_active_session(): void
    {
        $user = User::factory()->create();
        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->get('/admin')->assertForbidden();

        $grant = ['action' => 'grant', 'userId' => $user->id];
        $this->artisan('admin:access', $grant)->assertSuccessful();
        $this->artisan('admin:access', $grant)->assertSuccessful();
        Auth::forgetGuards();
        $this->get('/admin')->assertOk();

        $revoke = ['action' => 'revoke', 'userId' => $user->id];
        $this->artisan('admin:access', $revoke)->assertSuccessful();
        $this->artisan('admin:access', $revoke)->assertSuccessful();
        Auth::forgetGuards();
        $this->get('/admin')->assertForbidden();
        $this->assertAuthenticatedAs($user);
    }

    public function test_the_command_rejects_invalid_actions_and_user_ids(): void
    {
        $user = User::factory()->create();

        $this->artisan('admin:access', ['action' => 'delete', 'userId' => $user->id])
            ->expectsOutput('Action must be grant or revoke.')->assertFailed();
        $this->artisan('admin:access', ['action' => 'grant', 'userId' => 'invalid'])
            ->expectsOutput('User ID must be a positive integer.')->assertFailed();
        $this->artisan('admin:access', ['action' => 'grant', 'userId' => $user->id + 1])
            ->expectsOutput('User '.($user->id + 1).' was not found.')->assertFailed();
        $this->assertFalse($user->refresh()->is_admin);
    }
}
