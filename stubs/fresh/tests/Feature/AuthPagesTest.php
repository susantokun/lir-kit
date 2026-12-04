<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_sign_in_page_opens_and_registration_is_closed(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/register')->assertNotFound();
    }

    public function test_a_switched_off_account_cannot_sign_in(): void
    {
        $user = User::factory()->create(['status' => 'inactive']);

        $this->post('/login', ['email' => $user->email, 'password' => 'password']);
        $this->assertGuest();
    }

    public function test_dashboard_needs_a_signed_in_and_verified_user(): void
    {
        $this->get('/dashboard')->assertRedirect('/login');
        $this->actingAs(User::factory()->unverified()->create())->get('/dashboard')->assertRedirect('/email/verify');
        $this->followingRedirects()->actingAs(User::factory()->create())->get('/dashboard')->assertOk();
    }

    public function test_a_person_can_sign_in_with_their_password(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_settings_are_closed_to_someone_without_the_permission(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/lir-kit/mail-settings')->assertForbidden();
    }
}
