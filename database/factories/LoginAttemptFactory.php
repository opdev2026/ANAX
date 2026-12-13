<?php

namespace Database\Factories;

use App\Models\LoginAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LoginAttempt>
 */
class LoginAttemptFactory extends Factory
{
    /**
     * @var class-string<LoginAttempt>
     */
    protected $model = LoginAttempt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'email' => fake()->safeEmail(),
            'user_id' => null,
            'ip' => fake()->ipv4(),
            'user_agent' => fake()->userAgent(),
            'succeeded' => false,
            'created_at' => now(),
        ];
    }

    public function succeeded(): static
    {
        return $this->state(fn (): array => ['succeeded' => true]);
    }
}
