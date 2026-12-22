<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $response = $this->get(route('auth.register'));

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        config(['auth.email_verification.enabled' => false]);
        $response = $this->post(route('register.post'), [
            'first_name' => 'Test',
            'last_name' => 'User',
            'email' => 'test@example.com',
            'password' => 'password123',
            'agree_terms' => 'yes',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home'));
    }
}
