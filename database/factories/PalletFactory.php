<?php

namespace Database\Factories;

use App\Enums\PalletStatus;
use App\Models\Pallet;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pallet>
 */
class PalletFactory extends Factory
{
    /**
     * @var class-string<Pallet>
     */
    protected $model = Pallet::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'PLT-'.fake()->unique()->numerify('######'),
            'warehouse_id' => Warehouse::factory(),
            'location_id' => null,
            'status' => PalletStatus::Open,
            'is_mixed' => false,
        ];
    }

    public function dissolved(): static
    {
        return $this->state(fn (): array => ['status' => PalletStatus::Dissolved]);
    }
}
