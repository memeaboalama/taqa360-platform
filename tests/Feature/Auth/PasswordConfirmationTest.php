<?php

namespace Tests\Feature\Auth;

use App\Domain\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PasswordConfirmationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unverified_login_is_routed_to_the_otp_verification_flow(): void
    {
        $user = User::factory()->create(['email_verified_at' => null]);
        $user->forceFill(['password' => Hash::make('password')])->save();

        $response = $this->post(route('auth.login.post'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('verify'));
        $this->assertGuest();
        $this->assertSame($user->id, session('ecommerce_user_id_for_verification'));
    }

    public function test_password_update_requires_an_authenticated_customer(): void
    {
        $response = $this->post(route('account.update-password'), [
            'current_password' => 'password',
            'password' => 'new-password',
            'password_confirmation' => 'new-password',
        ]);

        $response->assertRedirect(route('auth.login'));
    }
}
