<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_members_are_redirected_to_the_login_page(): void
    {
        $response = $this->get('/admin');
        $response->assertRedirect('/admin/login');
    }

    public function test_authenticated_users_can_visit_the_dashboard(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('/admin');

        $response->assertOk();
    }

    public function test_authenticated_users_see_the_session_expiration_dialog(): void
    {
        config(['session.lifetime' => 15]);
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get('/admin');

        $response
            ->assertOk()
            ->assertSee('data-session-expiration', escape: false)
            ->assertSee('data-session-lifetime-minutes="15"', escape: false)
            ->assertSeeText('La sesión expiró')
            ->assertSeeText('Autenticarse nuevamente');
    }
}
