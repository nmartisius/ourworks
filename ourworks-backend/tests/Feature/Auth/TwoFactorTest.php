<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    public function test_setting_up_shows_a_qr_code_and_only_turns_on_after_a_valid_code(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/user/two-factor', ['password' => 'wrong'])->assertUnprocessable();
        $secret = $this->actingAs($user)->postJson('/api/v1/user/two-factor', ['password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.qr_svg', fn (string $svg): bool => str_starts_with($svg, '<svg'))
            ->json('data.secret');

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
        $this->actingAs($user)->postJson('/api/v1/user/two-factor/confirm', ['code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'That code is not valid.']);

        $this->actingAs($user)->postJson('/api/v1/user/two-factor/confirm', ['code' => $this->codeFor($secret)])
            ->assertOk()
            ->assertJsonCount(8, 'data.recovery_codes');

        $this->assertTrue($user->fresh()->hasTwoFactorEnabled());
        $this->actingAs($user)->getJson('/api/v1/user')->assertJsonPath('data.two_factor_enabled', true);
    }

    public function test_secrets_are_encrypted_and_recovery_codes_only_stored_as_hashes(): void
    {
        $user = User::factory()->create();
        $secret = $this->enable($user, $codes);

        $row = DB::table('users')->where('id', $user->id)->first();
        $this->assertStringNotContainsString($secret, $row->two_factor_secret);
        $this->assertStringNotContainsString($codes[0], $row->two_factor_recovery_codes);
    }

    public function test_sign_in_asks_for_a_code_before_signing_in(): void
    {
        $user = User::factory()->create(['email' => 'reader@example.com']);
        $secret = $this->enable($user);

        $this->fromFrontend()->postJson('/api/v1/auth/login', ['email' => 'reader@example.com', 'password' => 'password'])
            ->assertOk()
            ->assertExactJson(['two_factor_required' => true]);
        $this->assertGuest('web');

        $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->codeFor($secret)])
            ->assertOk()
            ->assertJsonPath('data.email', 'reader@example.com');
        $this->assertAuthenticatedAs($user, 'web');
    }

    public function test_a_code_works_only_once(): void
    {
        $user = User::factory()->create(['email' => 'reader@example.com']);
        $secret = $this->enable($user);
        $code = $this->codeFor($secret);

        $this->signInWithPassword();
        $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->signInWithPassword();
        $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $code])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'That code is not valid.']);
    }

    public function test_a_recovery_code_signs_in_once(): void
    {
        $user = User::factory()->create(['email' => 'reader@example.com']);
        $this->enable($user, $codes);

        $this->signInWithPassword();
        $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => strtoupper($codes[0])])->assertOk();
        $this->app['auth']->forgetGuards();

        $this->signInWithPassword();
        $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $codes[0]])->assertUnprocessable();
        $this->assertCount(7, $user->fresh()->two_factor_recovery_codes);
    }

    public function test_the_challenge_needs_a_recent_password_sign_in(): void
    {
        $user = User::factory()->create(['email' => 'reader@example.com']);
        $secret = $this->enable($user);

        $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->codeFor($secret)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'Your sign-in has expired.']);

        $this->signInWithPassword();
        $this->travel(6)->minutes();
        $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => $this->codeFor($secret)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'Your sign-in has expired.']);
        $this->assertGuest('web');
    }

    public function test_guessing_codes_is_rate_limited(): void
    {
        $user = User::factory()->create(['email' => 'reader@example.com']);
        $this->enable($user);
        $this->signInWithPassword();

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => '123456'])->assertUnprocessable();
        }

        $this->fromFrontend()->postJson('/api/v1/auth/two-factor-challenge', ['code' => '123456'])->assertTooManyRequests();
    }

    public function test_turning_it_off_needs_the_password_and_a_code(): void
    {
        $user = User::factory()->create();
        $secret = $this->enable($user);

        // The password check reads the web guard; earlier requests made sanctum the default one.
        $this->actingAs($user, 'web')->deleteJson('/api/v1/user/two-factor', ['password' => 'password', 'code' => '000000'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['code' => 'That code is not valid.']);
        $this->actingAs($user, 'web')->deleteJson('/api/v1/user/two-factor', ['password' => 'password', 'code' => $this->codeFor($secret)])
            ->assertNoContent();

        $this->assertFalse($user->fresh()->hasTwoFactorEnabled());
    }

    public function test_staff_without_two_factor_cannot_use_the_moderation_tools(): void
    {
        $moderator = User::factory()->moderator()->withoutTwoFactor()->create();
        $admin = User::factory()->admin()->withoutTwoFactor()->create();

        $this->actingAs($moderator)->getJson('/api/v1/moderation/reports')
            ->assertForbidden()
            ->assertJsonPath('message', 'Turn on two-factor authentication on your account page to use the moderation tools.');
        $this->actingAs($admin)->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_admin_can_reset_someone_elses_two_factor_but_not_their_own(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();
        $this->enable($user);

        $this->actingAs($admin)->deleteJson("/api/v1/admin/users/{$user->id}/two-factor")
            ->assertOk()
            ->assertJsonPath('data.two_factor_enabled', false);
        $this->actingAs($admin)->deleteJson("/api/v1/admin/users/{$admin->id}/two-factor")->assertForbidden();

        $this->assertDatabaseHas('moderation_actions', ['action' => 'account.two_factor_reset', 'subject_id' => $user->id]);
    }

    /**
     * Turn two-factor authentication on, returning the secret (and the recovery codes by reference).
     *
     * @param  list<string>|null  $codes
     */
    private function enable(User $user, ?array &$codes = null): string
    {
        $secret = $this->actingAs($user)->postJson('/api/v1/user/two-factor', ['password' => 'password'])->json('data.secret');
        $codes = $this->actingAs($user)->postJson('/api/v1/user/two-factor/confirm', ['code' => $this->codeFor($secret)])->json('data.recovery_codes');
        // The confirmation used up the current code; later sign-ins need the next one.
        $this->travel(31)->seconds();
        $this->app['auth']->forgetGuards();

        return $secret;
    }

    private function signInWithPassword(): void
    {
        $this->fromFrontend()->postJson('/api/v1/auth/login', ['email' => 'reader@example.com', 'password' => 'password'])
            ->assertJsonPath('two_factor_required', true);
    }

    private function codeFor(string $secret): string
    {
        return app(Google2FA::class)->getCurrentOtp($secret);
    }
}
