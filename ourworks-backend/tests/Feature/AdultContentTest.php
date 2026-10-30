<?php

namespace Tests\Feature;

use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class AdultContentTest extends TestCase
{
    use RefreshDatabase;

    #[TestWith(['Mature'])]
    #[TestWith(['Explicit'])]
    #[TestWith(['Not Rated'])]
    public function test_guests_do_not_see_adult_works_when_browsing(string $rating): void
    {
        $teen = $this->workRated('Teen and Up');
        $this->workRated($rating);

        $this->getJson('/api/v1/works')->assertOk()->assertJsonPath('data.*.id', [$teen->id]);
    }

    public function test_guests_opening_an_adult_work_are_told_to_register(): void
    {
        $work = $this->workRated('Explicit');
        $chapter = $work->chapters()->sole();

        $this->getJson("/api/v1/works/{$work->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'This work is only available to registered users.');
        $this->getJson("/api/v1/works/{$work->id}/chapters/{$chapter->id}")->assertForbidden();
    }

    public function test_signed_in_users_see_adult_works_but_must_confirm_their_age_to_open_them(): void
    {
        $work = $this->workRated('Mature');
        $reader = User::factory()->create();

        $this->actingAs($reader)->getJson('/api/v1/works')->assertJsonPath('data.*.id', [$work->id]);
        $this->actingAs($reader)->getJson("/api/v1/works/{$work->id}")
            ->assertForbidden()
            ->assertJsonPath('message', 'Confirm that you are 18 or older to read this work.');

        $this->actingAs($reader)->postJson('/api/v1/user/adult-confirmation')
            ->assertOk()
            ->assertJsonPath('data.adult_confirmed', true);

        $this->actingAs($reader)->getJson("/api/v1/works/{$work->id}")->assertOk();
        $this->actingAs($reader)->getJson("/api/v1/works/{$work->id}/chapters/{$work->chapters()->sole()->id}")->assertOk();
    }

    public function test_confirming_keeps_the_original_time(): void
    {
        $reader = User::factory()->create(['adult_confirmed_at' => now()->subYear()]);

        $this->actingAs($reader)->postJson('/api/v1/user/adult-confirmation')->assertOk();

        $this->assertTrue($reader->fresh()->adult_confirmed_at->lt(now()->subMonths(11)));
    }

    public function test_guests_cannot_confirm(): void
    {
        $this->postJson('/api/v1/user/adult-confirmation')->assertUnauthorized();
    }

    public function test_authors_always_see_their_own_adult_works(): void
    {
        $work = $this->workRated('Explicit');

        $this->actingAs($work->pseudonym->user)->getJson("/api/v1/works/{$work->id}")->assertOk();
    }

    public function test_drafts_still_answer_404_rather_than_revealing_their_rating(): void
    {
        $draft = Work::factory()->withTags([Tag::query()->where('name', 'Explicit')->sole()])->create();

        $this->getJson("/api/v1/works/{$draft->id}")->assertNotFound();
    }

    public function test_rating_presets_say_which_are_adult(): void
    {
        $this->getJson('/api/v1/tags/categories')
            ->assertJsonPath('data.0.presets.*.is_adult', [false, false, true, true, true]);
    }

    private function workRated(string $rating): Work
    {
        return Work::factory()->published()->withTags([Tag::query()->where('category', 'rating')->where('name', $rating)->sole()])->create();
    }
}
