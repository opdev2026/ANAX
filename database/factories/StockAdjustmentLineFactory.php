<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockAdjustmentLine>
 */
class StockAdjustmentLineFactory extends Factory
{
    /**
     * @var class-string<StockAdjustmentLine>
     */
    protected $model = StockAdjustmentLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stock_adjustment_id' => StockAdjustment::factory(),
            'product_id' => Product::factory(),
            'lot_id' => null,
            'location_id' => Location::factory(),
            'qty_delta' => -2,
            'unit_cost_cents' => 500,
            'value_cents' => -1000,
        ];
    }

    /**
     * Ties the line to a lot of its product.
     */
    public function forLot(Lot $lot): static
    {
        return $this->state(fn (): array => ['product_id' => $lot->product_id, 'lot_id' => $lot->getKey()]);
    }
}
