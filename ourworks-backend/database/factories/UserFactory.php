<?php

namespace Database\Factories;

use App\Models\Pseudonym;
use App\Models\User;
use App\UserRole;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FA\Google2FA;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Every account has a pseudonym (the database enforces it at commit), so
     * give one to any user created without them.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            if ($user->pseudonyms()->doesntExist()) {
                Pseudonym::factory()->for($user)->create();
            }
        });
    }

    /**
     * Create users and their pseudonyms in one transaction, so the deferred
     * "every user has a pseudonym" check passes outside of tests too.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function create($attributes = [], ?Model $parent = null)
    {
        return DB::transaction(fn () => parent::create($attributes, $parent));
    }

    /**
     * Staff states come with two-factor authentication, which the moderation
     * tools require; chain withoutTwoFactor() to test that requirement.
     */
    public function moderator(): static
    {
        return $this->withTwoFactor()->state(fn (array $attributes) => ['role' => UserRole::Moderator]);
    }

    public function admin(): static
    {
        return $this->withTwoFactor()->state(fn (array $attributes) => ['role' => UserRole::Admin]);
    }

    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => app(Google2FA::class)->generateSecretKey(),
            'two_factor_confirmed_at' => now(),
        ]);
    }

    public function withoutTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
        ]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
