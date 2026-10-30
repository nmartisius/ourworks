<?php

namespace Tests\Feature\Admin;

use App\Models\ModerationAction;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_moderators_cannot_manage_accounts(): void
    {
        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/admin/users')->assertForbidden();
    }

    public function test_admin_can_find_accounts_by_email_with_their_pseudonyms(): void
    {
        $user = User::factory()->create(['email' => 'writer@example.com']);
        User::factory()->create(['email' => 'reader@example.com']);

        $this->actingAs(User::factory()->admin()->create())->getJson('/api/v1/admin/users?q=writer')
            ->assertOk()
            ->assertJsonPath('data.*.email', ['writer@example.com'])
            ->assertJsonPath('data.0.pseudonyms.0.id', $user->pseudonyms()->sole()->id);
    }

    public function test_admin_can_change_roles_and_it_is_logged(): void
    {
        $admin = User::factory()->admin()->create();
        $user = User::factory()->create();

        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$user->id}/role", ['role' => 'moderator'])
            ->assertOk()
            ->assertJsonPath('data.role', 'moderator');

        $this->assertDatabaseHas('moderation_actions', ['action' => 'account.role_changed', 'subject_type' => 'user', 'subject_id' => $user->id]);
    }

    public function test_admin_cannot_change_their_own_role(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$admin->id}/role", ['role' => 'user'])->assertForbidden();
    }

    public function test_admin_can_demote_another_admin(): void
    {
        $admin = User::factory()->admin()->create();
        $other = User::factory()->admin()->create();

        // Admins can't demote themselves, so this always leaves at least one admin.
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$other->id}/role", ['role' => 'moderator'])
            ->assertOk()
            ->assertJsonPath('data.role', 'moderator');
    }

    public function test_orphan_account_role_cannot_be_changed(): void
    {
        $orphan = User::query()->where('email', User::ORPHAN_ACCOUNT_EMAIL)->sole();

        $this->actingAs(User::factory()->admin()->create())->putJson("/api/v1/admin/users/{$orphan->id}/role", ['role' => 'admin'])
            ->assertForbidden();
    }

    public function test_moderation_log_hides_emails_from_moderators(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'boss@example.com']);
        $user = User::factory()->create(['email' => 'private@example.com']);
        $this->actingAs($admin)->putJson("/api/v1/admin/users/{$user->id}/role", ['role' => 'moderator']);

        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/moderation/log')
            ->assertOk()
            ->assertJsonPath('data.0.subject_label', "Account #{$user->id}")
            ->assertJsonMissingPath('data.0.actor.email')
            ->assertDontSee('private@example.com')
            ->assertDontSee('boss@example.com');
        $this->actingAs($admin)->getJson('/api/v1/moderation/log')
            ->assertJsonPath('data.0.subject_label', 'private@example.com')
            ->assertJsonPath('data.0.actor.email', 'boss@example.com');
    }

    public function test_user_role_command_promotes_an_account(): void
    {
        $user = User::factory()->create(['email' => 'founder@example.com']);

        $this->artisan('user:role', ['email' => 'Founder@Example.com', 'role' => 'admin'])->assertSuccessful();
        $this->artisan('user:role', ['email' => 'founder@example.com', 'role' => 'emperor'])->assertFailed();

        $this->assertSame('admin', $user->fresh()->role->value);
        $this->assertSame(0, ModerationAction::query()->count());
    }

    public function test_users_see_their_own_role(): void
    {
        $this->actingAs(User::factory()->moderator()->create())->getJson('/api/v1/user')->assertJsonPath('data.role', 'moderator');
        $this->assertSame(0, Work::query()->count());
    }
}
