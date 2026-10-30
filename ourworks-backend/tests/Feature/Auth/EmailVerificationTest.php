<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Turn the emailed frontend link into the API request the frontend makes.
     */
    private function verificationRequestPath(User $user): string
    {
        $url = (new VerifyEmail)->toMail($user)->actionUrl;
        $this->assertStringStartsWith(config('app.frontend_url').'/verify-email?', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        return "/api/v1/auth/email/verify/{$query['id']}/{$query['hash']}?".http_build_query([
            'expires' => $query['expires'],
            'signature' => $query['signature'],
        ]);
    }

    public function test_emailed_link_verifies_the_user(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson($this->verificationRequestPath($user))
            ->assertOk()
            ->assertJsonPath('data.email_verified', true);

        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_tampered_signature_is_rejected(): void
    {
        $user = User::factory()->unverified()->create();
        $path = preg_replace('/signature=[^&]+/', 'signature=forged', $this->verificationRequestPath($user));

        $this->actingAs($user)->postJson($path)->assertForbidden();

        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_link_cannot_verify_a_different_signed_in_user(): void
    {
        $owner = User::factory()->unverified()->create();
        $attacker = User::factory()->unverified()->create();

        $this->actingAs($attacker)->postJson($this->verificationRequestPath($owner))->assertForbidden();

        $this->assertFalse($attacker->fresh()->hasVerifiedEmail());
    }

    public function test_unverified_users_cannot_manage_pseudonyms(): void
    {
        $user = User::factory()->unverified()->create();

        $this->actingAs($user)->postJson('/api/v1/user/pseudonyms', ['name' => 'Inkwell'])
            ->assertForbidden()
            ->assertJsonPath('message', 'Your email address is not verified.');
    }
}
