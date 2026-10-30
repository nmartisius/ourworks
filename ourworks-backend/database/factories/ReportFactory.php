<?php

namespace Database\Factories;

use App\Models\Report;
use App\Models\User;
use App\Models\Work;
use App\ReportReason;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Open reports about a published work, unless given another subject with for().
 *
 * @extends Factory<Report>
 */
class ReportFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reporter_id' => User::factory(),
            'subject_type' => 'work',
            'subject_id' => fn () => Work::factory()->published()->create()->id,
            'reason' => fake()->randomElement(ReportReason::cases()),
            'details' => fake()->sentence(),
        ];
    }
}
