<?php

namespace Tests\Feature\Auth;

use App\LegalPage;
use App\Models\Pseudonym;
use App\Models\User;
use App\Notifications\RegistrationAttempted;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return [
            'email' => 'Reader@Example.com',
            'password' => 'correct-horse-battery',
            'password_confirmation' => 'correct-horse-battery',
            'pseudonym' => 'Inkwell',
            'age_confirmed' => true,
            'terms_accepted' => true,
            ...$overrides,
        ];
    }

    public function test_registration_creates_an_account_with_its_first_pseudonym_and_signs_in(): void
    {
        Notification::fake();

        $response = $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('data.email', 'reader@example.com')
            ->assertJsonPath('data.email_verified', false)
            ->assertJsonPath('data.pseudonyms.0.name', 'Inkwell')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.pseudonyms.0.user_id');

        $user = User::query()->where('email', 'reader@example.com')->sole();
        $this->assertAuthenticatedAs($user, 'web');
        Notification::assertSentTo($user, VerifyEmail::class);
    }

    public function test_taken_email_is_reported_and_its_owner_is_emailed(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'reader@example.com']);

        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload(['email' => 'READER@example.com']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'An account with this email already exists. We have sent that address an email with sign-in instructions.']);

        Notification::assertSentTo($owner, RegistrationAttempted::class);
        $this->assertSame(1, User::query()->where('email', 'reader@example.com')->count());
    }

    public function test_taken_email_owner_is_emailed_at_most_once_an_hour(): void
    {
        Notification::fake();
        $owner = User::factory()->create(['email' => 'reader@example.com']);

        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload())->assertUnprocessable();
        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload())->assertUnprocessable();

        Notification::assertSentToTimes($owner, RegistrationAttempted::class, 1);
    }

    public function test_password_must_be_at_least_twelve_characters(): void
    {
        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload([
            'password' => 'short-pass1',
            'password_confirmation' => 'short-pass1',
        ]))->assertUnprocessable()->assertJsonValidationErrors(['password' => 'at least 12 characters']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function invalidPseudonyms(): array
    {
        return [
            'too short' => ['ab', 'Names must be 3–30 characters'],
            'too long' => [str_repeat('a', 31), 'Names must be 3–30 characters'],
            'spaces' => ['ink well', 'Names must be 3–30 characters'],
            'markup' => ['<script>', 'Names must be 3–30 characters'],
            'non-ascii lookalike' => ['Inkwеll', 'Names must be 3–30 characters'],
            'leading separator' => ['_Inkwell', 'Names must be 3–30 characters'],
            'doubled separator' => ['Ink__well', 'Names must be 3–30 characters'],
            'reserved' => ['Admin', 'This name is reserved.'],
            'reserved lookalike' => ['Adm1n', 'This name is reserved.'],
            'reserved with separators' => ['ad_min', 'This name is reserved.'],
            'contains the site name' => ['OurWorks_Team', 'This name is reserved.'],
            'contains a protected term lookalike' => ['TheOfficia1', 'This name is reserved.'],
        ];
    }

    #[DataProvider('invalidPseudonyms')]
    public function test_pseudonym_must_be_a_valid_unreserved_name(string $name, string $message): void
    {
        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload(['pseudonym' => $name]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pseudonym' => $message]);

        $this->assertDatabaseMissing('users', ['email' => 'reader@example.com']);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function lookalikesOfInkwell(): array
    {
        return [
            'different case' => ['INKWELL'],
            'separators' => ['Ink_Well'],
            'one for l' => ['Inkwe11'],
            'l for I' => ['lnkwell'],
        ];
    }

    #[DataProvider('lookalikesOfInkwell')]
    public function test_pseudonym_cannot_look_like_an_existing_one(string $name): void
    {
        Pseudonym::factory()->create(['name' => 'Inkwell']);

        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload(['pseudonym' => $name]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['pseudonym' => 'This name is taken or too similar to an existing name.']);
    }

    public function test_registration_records_the_age_confirmation_and_accepted_terms(): void
    {
        Notification::fake();

        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload())->assertCreated();

        $user = User::query()->where('email', 'reader@example.com')->sole();
        $this->assertNotNull($user->age_confirmed_at);
        $this->assertNotNull($user->terms_accepted_at);
        $this->assertSame(LegalPage::Terms->version(), $user->terms_version);
    }

    public function test_registration_requires_confirming_the_minimum_age(): void
    {
        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload(['age_confirmed' => false]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['age_confirmed' => 'You must be at least 16 years old to join.']);

        $this->assertDatabaseMissing('users', ['email' => 'reader@example.com']);
    }

    public function test_registration_requires_accepting_the_terms(): void
    {
        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload(['terms_accepted' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['terms_accepted' => 'Agree to the Terms of Service and Privacy Policy to join.']);
    }

    public function test_registration_requires_passing_the_bot_check_when_turnstile_is_on(): void
    {
        config(['services.turnstile.secret_key' => 'secret', 'services.turnstile.site_key' => 'site']);
        Http::fake(['challenges.cloudflare.com/*' => Http::sequence()->push(['success' => false])->push(['success' => true])]);

        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['turnstile_token' => 'Please complete the bot check.']);
        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload(['turnstile_token' => 'bad-token']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['turnstile_token' => 'The bot check failed.']);
        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload(['turnstile_token' => 'good-token']))
            ->assertCreated();

        Http::assertSent(fn ($request): bool => $request['secret'] === 'secret' && $request['response'] === 'good-token');
    }

    public function test_registration_fails_closed_when_cloudflare_cannot_be_reached(): void
    {
        config(['services.turnstile.secret_key' => 'secret']);
        Http::fake(['challenges.cloudflare.com/*' => Http::failedConnection()]);

        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload(['turnstile_token' => 'token']))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('turnstile_token');
    }

    public function test_the_frontend_gets_the_site_key_only_when_turnstile_is_on(): void
    {
        $this->getJson('/api/v1/config')->assertJsonPath('data.turnstile_site_key', null);

        config(['services.turnstile.secret_key' => 'secret', 'services.turnstile.site_key' => 'site']);
        $this->getJson('/api/v1/config')->assertJsonPath('data.turnstile_site_key', 'site');
    }

    public function test_registration_ignores_privileged_fields(): void
    {
        $this->fromFrontend()->postJson('/api/v1/auth/register', $this->payload([
            'email_verified_at' => now()->toIso8601String(),
            'avatar_path' => '../../.env',
        ]))->assertCreated();

        $user = User::query()->where('email', 'reader@example.com')->sole();
        $this->assertNull($user->email_verified_at);
        $this->assertNull($user->avatar_path);
    }

    public function test_registration_is_rate_limited(): void
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->fromFrontend()->postJson('/api/v1/auth/register', [])->assertUnprocessable();
        }

        $this->fromFrontend()->postJson('/api/v1/auth/register', [])->assertTooManyRequests();
    }
}
