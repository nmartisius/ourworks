<?php

namespace Database\Factories;

use App\Models\Pseudonym;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pseudonym>
 */
class PseudonymFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->regexify('[a-z]{4,12}_[0-9]{4}'),
        ];
    }
}
