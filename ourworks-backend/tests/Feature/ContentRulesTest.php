<?php

namespace Tests\Feature;

use App\ContentRules;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContentRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_anyone_can_read_the_current_rules(): void
    {
        $this->getJson('/api/v1/content-rules')
            ->assertOk()
            ->assertJsonPath('data.version', ContentRules::VERSION)
            ->assertJsonPath('data.html', fn (string $html): bool => str_contains($html, '<h2>Never allowed</h2>'));
    }

    public function test_posting_a_work_requires_agreeing_to_the_rules(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/works', $this->payload($user))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content_rules_version' => 'Agree to the content rules before posting.']);

        $this->assertSame(0, Work::query()->count());
    }

    public function test_agreeing_to_an_outdated_version_is_refused(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/works', [...$this->payload($user), 'content_rules_version' => '2000-01-01'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['content_rules_version' => 'The content rules have changed.']);
    }

    public function test_the_agreed_version_is_recorded_on_the_work(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson('/api/v1/works', [...$this->payload($user), 'content_rules_version' => ContentRules::VERSION])
            ->assertCreated();

        $this->assertSame(ContentRules::VERSION, Work::query()->sole()->content_rules_version);
    }

    public function test_editing_a_work_does_not_ask_again(): void
    {
        $work = Work::factory()->create();

        $this->actingAs($work->pseudonym->user)->putJson("/api/v1/works/{$work->id}", ['title' => 'Renamed'])->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(User $user): array
    {
        return [
            'pseudonym_id' => $user->pseudonyms()->sole()->id,
            'title' => 'Rule follower',
            'tags' => [
                ['category' => 'rating', 'name' => 'General Audiences'],
                ['category' => 'warning', 'name' => 'No Warnings Apply'],
            ],
        ];
    }
}
