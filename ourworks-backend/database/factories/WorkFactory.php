<?php

namespace Database\Factories;

use App\Models\Chapter;
use App\Models\Tag;
use App\Models\User;
use App\Models\Work;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Works are drafts with no chapters or tags unless made published() or withTags().
 *
 * @extends Factory<Work>
 */
class WorkFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pseudonym_id' => fn () => User::factory()->create()->pseudonyms()->sole()->id,
            'title' => fake()->sentence(4),
            'summary' => fake()->paragraph(),
        ];
    }

    /**
     * Attach existing tags, e.g. presets looked up by name.
     *
     * @param  iterable<Tag>  $tags
     */
    public function withTags(iterable $tags): static
    {
        return $this->afterCreating(function (Work $work) use ($tags): void {
            $tagIds = collect($tags)->map(fn (Tag $tag): int => $tag->id)->all();

            $work->tags()->attach($tagIds);
            Tag::refreshWorkCounts($tagIds);
        });
    }

    /**
     * A published work with one published chapter.
     */
    public function published(): static
    {
        return $this->afterCreating(function (Work $work): void {
            Chapter::factory()->for($work)->published()->create();

            $work->forceFill(['published_at' => now()])->save();
            $work->refreshStats();
        });
    }
}
