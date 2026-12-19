<?php

namespace Database\Factories;

use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\StockBalance;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Writes balance rows directly for test setup. Production stock changes go through InventoryService.
 *
 * @extends Factory<StockBalance>
 */
class StockBalanceFactory extends Factory
{
    /**
     * @var class-string<StockBalance>
     */
    protected $model = StockBalance::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $location = Location::factory()->create();
        $product = Product::factory()->create();

        return [
            'product_id' => $product->getKey(),
            'product_variant_id' => null,
            'lot_id' => Lot::factory()->create(['product_id' => $product->getKey()])->getKey(),
            'location_id' => $location->getKey(),
            'warehouse_id' => $location->warehouse_id,
            'pallet_id' => null,
            'status' => StockStatus::Available,
            'qty_on_hand' => 10,
            'qty_reserved' => 0,
        ];
    }

    public function withQuantity(float $onHand, float $reserved = 0): static
    {
        return $this->state(fn (): array => ['qty_on_hand' => $onHand, 'qty_reserved' => $reserved]);
    }

    public function withStatus(StockStatus $status): static
    {
        return $this->state(fn (): array => ['status' => $status]);
    }
}
