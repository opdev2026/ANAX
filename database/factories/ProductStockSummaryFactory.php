<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductStockSummary;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductStockSummary>
 */
class ProductStockSummaryFactory extends Factory
{
    /**
     * @var class-string<ProductStockSummary>
     */
    protected $model = ProductStockSummary::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'product_variant_id' => null,
            'warehouse_id' => Warehouse::factory(),
            'qty_on_hand' => 0,
            'qty_reserved' => 0,
            'qty_available' => 0,
            'value_cents' => 0,
        ];
    }
}
