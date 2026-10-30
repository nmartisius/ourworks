<?php

namespace Database\Factories;

use App\Models\Tag;
use App\TagCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Open-category tags; the preset rating and warning tags come from the migration.
 *
 * @extends Factory<Tag>
 */
class TagFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'category' => fake()->randomElement([TagCategory::Fandom, TagCategory::Pairing, TagCategory::Character, TagCategory::Freeform]),
            'name' => fake()->unique()->words(2, asText: true),
        ];
    }
}
