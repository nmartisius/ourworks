<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ConfirmEmailChange;
use App\Notifications\EmailChanged;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailChangeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Notification::fake();
    }

    public function test_requesting_a_change_emails_the_new_address_and_keeps_the_old_one_for_now(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)->postJson('/api/v1/user/email', ['email' => ' New@Example.com ', 'password' => 'password'])
            ->assertOk()
            ->assertJsonPath('data.email', 'old@example.com')
            ->assertJsonPath('data.pending_email', 'new@example.com');

        Notification::assertSentTo(
            new AnonymousNotifiable,
            ConfirmEmailChange::class,
            fn ($notification, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'new@example.com',
        );
    }

    public function test_requesting_a_change_needs_the_password_and_an_unused_address(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);
        $user = User::factory()->create(['email' => 'old@example.com']);

        $this->actingAs($user)->postJson('/api/v1/user/email', ['email' => 'new@example.com', 'password' => 'wrong'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('password');
        $this->actingAs($user)->postJson('/api/v1/user/email', ['email' => 'taken@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'already in use']);
        $this->actingAs($user)->postJson('/api/v1/user/email', ['email' => 'OLD@example.com', 'password' => 'password'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email' => 'already your email address']);
    }

    public function test_confirming_switches_the_address_and_tells_the_old_one(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $this->actingAs($user)->postJson('/api/v1/user/email', ['email' => 'new@example.com', 'password' => 'password']);

        $this->actingAs($user)->postJson($this->confirmUrl($user, 'new@example.com'))
            ->assertOk()
            ->assertJsonPath('data.email', 'new@example.com')
            ->assertJsonPath('data.pending_email', null)
            ->assertJsonPath('data.email_verified', true);

        Notification::assertSentTo(
            new AnonymousNotifiable,
            EmailChanged::class,
            fn ($notification, $channels, AnonymousNotifiable $notifiable): bool => $notifiable->routes['mail'] === 'old@example.com',
        );
    }

    public function test_the_link_only_works_signed_for_the_same_account_and_address(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $this->actingAs($user)->postJson('/api/v1/user/email', ['email' => 'new@example.com', 'password' => 'password']);

        $this->actingAs($user)->postJson("/api/v1/user/email/confirm/{$user->id}/".sha1('new@example.com'))->assertForbidden();
        $this->actingAs($user)->postJson($this->confirmUrl($user, 'other@example.com'))->assertForbidden();
        $this->actingAs(User::factory()->create())->postJson($this->confirmUrl($user, 'new@example.com'))->assertForbidden();

        $this->assertSame('old@example.com', $user->fresh()->email);
    }

    public function test_a_cancelled_change_cannot_be_confirmed(): void
    {
        $user = User::factory()->create(['email' => 'old@example.com']);
        $this->actingAs($user)->postJson('/api/v1/user/email', ['email' => 'new@example.com', 'password' => 'password']);

        $this->actingAs($user)->deleteJson('/api/v1/user/email/pending')->assertOk()->assertJsonPath('data.pending_email', null);
        $this->actingAs($user)->postJson($this->confirmUrl($user, 'new@example.com'))->assertForbidden();
    }

    private function confirmUrl(User $user, string $email): string
    {
        return URL::temporarySignedRoute('user.email.confirm', now()->addHour(), ['id' => $user->id, 'hash' => sha1($email)], absolute: false);
    }
}
