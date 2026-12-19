<?php

namespace Database\Factories;

use App\Enums\LocationType;
use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Location>
 */
class LocationFactory extends Factory
{
    /**
     * @var class-string<Location>
     */
    protected $model = Location::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'zone_id' => null,
            'code' => fake()->unique()->bothify('?-##-##-##'),
            'type' => LocationType::Storage,
            'aisle' => 'A',
            'rack' => '01',
            'level' => '01',
            'bin' => '01',
            'pick_sequence' => fake()->numberBetween(1, 999),
            'is_pick_face' => false,
            'allowed_status' => StockStatus::Available,
            'is_system' => false,
            'is_frozen' => false,
            'is_active' => true,
        ];
    }

    public function pickFace(): static
    {
        return $this->state(fn (): array => ['type' => LocationType::PickFace, 'is_pick_face' => true]);
    }

    public function ofType(LocationType $type): static
    {
        return $this->state(fn (): array => [
            'type' => $type,
            'allowed_status' => $type->defaultStatus(),
        ]);
    }

    public function frozen(): static
    {
        return $this->state(fn (): array => ['is_frozen' => true]);
    }

    public function system(LocationType $type, string $code): static
    {
        return $this->state(fn (): array => [
            'type' => $type,
            'allowed_status' => $type->defaultStatus(),
            'code' => $code,
            'is_system' => true,
        ]);
    }
}
