<?php

namespace Database\Factories;

use App\Models\Chapter;
use App\Models\Work;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Chapters are drafts unless made published(). The model appends them after
 * the work's existing chapters.
 *
 * @extends Factory<Chapter>
 */
class ChapterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'work_id' => Work::factory(),
            'title' => fake()->sentence(3),
            'body' => implode("\n\n", fake()->paragraphs(3)),
        ];
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes) => [
            'published_at' => now(),
        ]);
    }
}
