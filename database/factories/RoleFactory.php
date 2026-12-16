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
            'alert_on_new_device' => false,
            'is_system' => false,
        ];
    }

    public function alertsOnNewDevice(): static
    {
        return $this->state(fn (): array => ['alert_on_new_device' => true]);
    }

    public function system(): static
    {
        return $this->state(fn (): array => ['is_system' => true]);
    }
}
