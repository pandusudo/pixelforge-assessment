<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_home_shows_landing_page_to_guests()
    {
        $response = $this->get(route('home'));

        $response->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Landing')
            ->where('canRegister', true));
    }

    public function test_home_shows_landing_page_to_authenticated_users()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('home'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Landing'));
    }

    public function test_guest_auth_pages_redirect_authenticated_users_to_generate()
    {
        $this->actingAs(User::factory()->create());

        foreach (['login', 'register'] as $name) {
            $this->get(route($name))->assertRedirect(route('generate'));
        }
    }
}
