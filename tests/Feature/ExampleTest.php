<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_visitor_on_the_root_goes_to_login(): void
    {
        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_logged_user_on_the_root_goes_to_the_panel(): void
    {
        $user = User::factory()->create(['role' => 'owner', 'owner_slot' => 1, 'can_decide' => true]);

        $this->actingAs($user)->get('/')->assertRedirect(route('painel.index'));
    }

    public function test_logged_user_opening_login_goes_to_the_panel(): void
    {
        $user = User::factory()->create(['role' => 'owner', 'owner_slot' => 1, 'can_decide' => true]);

        $this->actingAs($user)->get('/login')->assertRedirect('/painel');
    }
}
