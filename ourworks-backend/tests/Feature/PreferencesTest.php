<?php

namespace Tests\Feature;

use App\Models\User;
use App\Theme;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_accounts_follow_the_device_theme(): void
    {
        $this->actingAs(User::factory()->create())->getJson('/api/v1/user')
            ->assertJsonPath('data.theme', null);
    }

    public function test_choosing_a_theme(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->putJson('/api/v1/user/preferences', ['theme' => 'dark'])
            ->assertOk()
            ->assertJsonPath('data.theme', 'dark');

        $this->assertSame(Theme::Dark, $user->fresh()->theme);
    }

    public function test_going_back_to_the_device_theme(): void
    {
        $user = User::factory()->create(['theme' => Theme::Dark]);

        $this->actingAs($user)->putJson('/api/v1/user/preferences', ['theme' => null])
            ->assertOk()
            ->assertJsonPath('data.theme', null);

        $this->assertNull($user->fresh()->theme);
    }

    public function test_unknown_themes_are_refused(): void
    {
        $this->actingAs(User::factory()->create())->putJson('/api/v1/user/preferences', ['theme' => 'neon'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('theme');
    }

    public function test_suspended_accounts_can_still_change_theme(): void
    {
        $user = User::factory()->create(['suspended_at' => now(), 'suspension_reason' => 'Spam']);

        $this->actingAs($user)->putJson('/api/v1/user/preferences', ['theme' => 'light'])->assertOk();
    }

    public function test_guests_cannot_save_preferences(): void
    {
        $this->putJson('/api/v1/user/preferences', ['theme' => 'dark'])->assertUnauthorized();
    }
}
