<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class PasswordResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_link_response_does_not_reveal_whether_an_account_exists(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'reader@example.com']);

        $known = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'Reader@example.com']);
        $unknown = $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com']);

        $known->assertOk();
        $unknown->assertOk();
        $this->assertSame($known->json(), $unknown->json());
        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user): bool {
            $url = $notification->toMail($user)->actionUrl;

            return str_starts_with($url, config('app.frontend_url').'/reset-password?token=');
        });
    }

    public function test_password_can_be_reset_with_a_valid_token(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);
        $token = Password::createToken($user);

        $this->postJson('/api/v1/auth/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'a-brand-new-passphrase',
            'password_confirmation' => 'a-brand-new-passphrase',
        ])->assertOk();

        $user->refresh();
        $this->assertTrue(Hash::check('a-brand-new-passphrase', $user->password));
        $this->assertNotSame('old-remember-token', $user->remember_token);
    }

    public function test_invalid_token_and_unknown_email_fail_identically(): void
    {
        $user = User::factory()->create();
        $payload = [
            'password' => 'a-brand-new-passphrase',
            'password_confirmation' => 'a-brand-new-passphrase',
        ];

        $badToken = $this->postJson('/api/v1/auth/reset-password', [...$payload, 'token' => 'forged', 'email' => $user->email]);
        $unknownEmail = $this->postJson('/api/v1/auth/reset-password', [...$payload, 'token' => 'forged', 'email' => 'nobody@example.com']);

        $badToken->assertUnprocessable()->assertJsonValidationErrors(['email' => 'invalid or has expired']);
        $this->assertSame($badToken->json(), $unknownEmail->json());
        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }

    public function test_password_change_requires_the_current_password(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/user/password', [
            'current_password' => 'not-my-password',
            'password' => 'a-brand-new-passphrase',
            'password_confirmation' => 'a-brand-new-passphrase',
        ])->assertUnprocessable()->assertJsonValidationErrors(['current_password' => 'password is incorrect']);
    }

    public function test_password_change_updates_the_hash_and_rotates_the_remember_token(): void
    {
        $user = User::factory()->create(['remember_token' => 'old-remember-token']);

        $this->actingAs($user)->putJson('/api/v1/user/password', [
            'current_password' => 'password',
            'password' => 'a-brand-new-passphrase',
            'password_confirmation' => 'a-brand-new-passphrase',
        ])->assertNoContent();

        $user->refresh();
        $this->assertTrue(Hash::check('a-brand-new-passphrase', $user->password));
        $this->assertNotSame('old-remember-token', $user->remember_token);
    }
}
