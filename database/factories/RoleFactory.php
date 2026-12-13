<?php

namespace Database\Factories;

use App\Models\Role;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Role>
 */
class RoleFactory extends Factory
{
    /**
     * @var class-string<Role>
     */
    protected $model = Role::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->slug(2),
            'guard_name' => 'web',
            'description' => fake()->sentence(),
            'requires_mfa' => false,
            'is_system' => false,
        ];
    }

    public function requiresMfa(): static
    {
        return $this->state(fn (): array => ['requires_mfa' => true]);
    }

    public function system(): static
    {
        return $this->state(fn (): array => ['is_system' => true]);
    }
}
