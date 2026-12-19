<?php

namespace Database\Factories;

use App\Enums\MovementType;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * Inserts a ledger row for tests of the ledger rules only (immutability, links). Stock is changed through
 * InventoryService, which also keeps balances in step.
 *
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * @var class-string<StockMovement>
     */
    protected $model = StockMovement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $product = Product::factory()->create();
        $location = Location::factory()->create();

        return [
            'uuid' => (string) Str::uuid(),
            'batch_uuid' => (string) Str::uuid(),
            'type' => MovementType::Receipt,
            'product_id' => $product->getKey(),
            'lot_id' => Lot::factory()->create(['product_id' => $product->getKey()])->getKey(),
            'warehouse_id' => Warehouse::query()->whereKey($location->warehouse_id)->value('id'),
            'from_location_id' => null,
            'to_location_id' => $location->getKey(),
            'to_status' => 'available',
            'qty' => 10,
            'unit_cost_cents' => 500,
            'total_cost_cents' => 5000,
            'user_id' => User::factory(),
            'occurred_at' => now(),
            'created_at' => now(),
        ];
    }
}
