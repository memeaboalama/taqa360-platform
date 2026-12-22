<?php

namespace Tests\Feature\Auth;

use App\Domain\User\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    public function test_otp_verification_redirects_to_registration_without_a_pending_user(): void
    {
        $this->get(route('verify'))->assertRedirect(route('auth.register'));
    }

    public function test_otp_verification_screen_is_available_for_the_pending_registration(): void
    {
        $user = User::factory()->create([
            'email_verified_at' => null,
        ]);

        $this->withSession([
            'ecommerce_user_id_for_verification' => $user->id,
            'ecommerce_user_email_for_verification' => $user->email,
        ])->get(route('verify'))->assertOk()->assertSee($user->email);
    }
}
