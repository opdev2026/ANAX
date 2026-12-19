<?php

namespace Database\Factories;

use App\Enums\LocationType;
use App\Models\Warehouse;
use App\Models\Zone;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Zone>
 */
class ZoneFactory extends Factory
{
    /**
     * @var class-string<Zone>
     */
    protected $model = Zone::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'code' => strtoupper(fake()->unique()->lexify('?')),
            'name' => fake()->words(2, true),
            'type' => null,
            'is_frozen' => false,
        ];
    }

    public function frozen(): static
    {
        return $this->state(fn (): array => ['is_frozen' => true]);
    }

    public function ofType(LocationType $type): static
    {
        return $this->state(fn (): array => ['type' => $type]);
    }
}
