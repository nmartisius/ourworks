<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_sign_in_with_any_casing_of_their_email(): void
    {
        $user = User::factory()->create(['email' => 'reader@example.com']);

        $this->fromFrontend()->postJson('/api/v1/auth/login', [
            'email' => ' Reader@Example.COM ',
            'password' => 'password',
        ])->assertOk()->assertJsonPath('data.email', 'reader@example.com');

        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_wrong_password_and_unknown_email_fail_identically(): void
    {
        User::factory()->create(['email' => 'reader@example.com']);

        $wrongPassword = $this->fromFrontend()->postJson('/api/v1/auth/login', [
            'email' => 'reader@example.com',
            'password' => 'not-the-password',
        ]);
        $unknownEmail = $this->fromFrontend()->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'not-the-password',
        ]);

        $wrongPassword->assertUnprocessable()->assertJsonValidationErrors(['email' => 'These credentials do not match our records.']);
        $this->assertSame($wrongPassword->json(), $unknownEmail->json());
        $this->assertGuest('web');
    }

    public function test_login_is_rate_limited_per_email(): void
    {
        User::factory()->create(['email' => 'reader@example.com']);

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->fromFrontend()->postJson('/api/v1/auth/login', [
                'email' => 'reader@example.com',
                'password' => 'wrong-password',
            ])->assertUnprocessable();
        }

        $this->fromFrontend()->postJson('/api/v1/auth/login', [
            'email' => 'reader@example.com',
            'password' => 'password',
        ])->assertTooManyRequests();
    }

    public function test_user_can_sign_out(): void
    {
        $user = User::factory()->create();

        config(['session.driver' => 'database']); // As in production; the test environment uses "array".

        $this->actingAs($user, 'web')->fromFrontend()->postJson('/api/v1/auth/logout')->assertNoContent();

        $this->assertGuest('web');
        $this->assertDatabaseMissing('sessions', ['user_id' => $user->id]);
    }

    public function test_guests_cannot_read_the_current_user(): void
    {
        $this->fromFrontend()->getJson('/api/v1/user')->assertUnauthorized();
    }

    public function test_current_user_includes_their_pseudonyms(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/v1/user')
            ->assertOk()
            ->assertJsonPath('data.id', $user->id)
            ->assertJsonCount(1, 'data.pseudonyms');
    }

    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/v1/user')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'DENY')
            ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'");
    }

    public function test_database_rejects_emails_that_are_not_lowercase(): void
    {
        $this->expectException(QueryException::class);

        DB::table('users')->insert([
            'email' => 'Mixed@Example.com',
            'password' => 'hash',
        ]);
    }
}
