<?php

namespace Tests\Feature\Auth;

use App\Domain\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_screen_can_be_rendered(): void
    {
        $response = $this->get(route('auth.login'));

        $response->assertStatus(200);
    }

    public function test_users_can_authenticate_using_the_login_screen(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'status' => 'active']);
        $user->forceFill(['password' => Hash::make('password')])->save();

        $response = $this->post(route('auth.login.post'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home'));
    }

    public function test_users_can_not_authenticate_with_invalid_password(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['password' => Hash::make('password')])->save();

        $this->post(route('auth.login.post'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $this->assertGuest();
    }

    public function test_users_are_redirected_back_to_checkout_after_login(): void
    {
        $user = User::factory()->create(['email_verified_at' => now(), 'status' => 'active']);
        $user->forceFill(['password' => Hash::make('password')])->save();
        $checkoutUrl = 'http://localhost/ar/checkout';

        $response = $this->from('/ar/checkout')->post(route('auth.login.post'), [
            'email' => $user->email,
            'password' => 'password',
            'redirect' => $checkoutUrl,
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect($checkoutUrl);
    }
}
