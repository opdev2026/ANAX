<?php

namespace Database\Factories;

use App\Enums\TransferState;
use App\Enums\TransferType;
use App\Models\Transfer;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Transfer>
 */
class TransferFactory extends Factory
{
    /**
     * @var class-string<Transfer>
     */
    protected $model = Transfer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $warehouse = Warehouse::factory()->create();

        return [
            'type' => TransferType::BinToBin,
            'state' => TransferState::Draft,
            'from_warehouse_id' => $warehouse->getKey(),
            'to_warehouse_id' => $warehouse->getKey(),
            'created_by' => User::factory(),
        ];
    }

    /**
     * Warehouse to warehouse, from one warehouse to a different one.
     */
    public function warehouseToWarehouse(): static
    {
        return $this->state(fn (): array => [
            'type' => TransferType::WarehouseToWarehouse,
            'to_warehouse_id' => Warehouse::factory(),
        ]);
    }

    public function inTransit(): static
    {
        return $this->state(fn (): array => ['state' => TransferState::InTransit, 'shipped_at' => now()]);
    }

    public function received(): static
    {
        return $this->state(fn (): array => ['state' => TransferState::Received, 'shipped_at' => now(), 'received_at' => now()]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['state' => TransferState::Completed, 'shipped_at' => now(), 'received_at' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['state' => TransferState::Cancelled]);
    }
}
