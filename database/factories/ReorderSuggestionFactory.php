<?php

namespace Database\Factories;

use App\Enums\ReorderSuggestionStatus;
use App\Models\Product;
use App\Models\ReorderSuggestion;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Product and unit are set by the caller (the unit is the product's buyable unit).
 *
 * @extends Factory<ReorderSuggestion>
 */
class ReorderSuggestionFactory extends Factory
{
    /**
     * @var class-string<ReorderSuggestion>
     */
    protected $model = ReorderSuggestion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'warehouse_id' => Warehouse::factory(),
            'qty_available' => 2,
            'qty_on_order' => 0,
            'qty_backordered' => 0,
            'reorder_point' => 10,
            'avg_daily_sales' => 1.5,
            'suggested_qty_base' => 24,
            'suggested_uom_qty' => 1,
            'status' => ReorderSuggestionStatus::Open,
            'generated_on' => now()->toDateString(),
        ];
    }

    public function dismissed(): static
    {
        return $this->state(fn (): array => ['status' => ReorderSuggestionStatus::Dismissed]);
    }

    public function converted(): static
    {
        return $this->state(fn (): array => ['status' => ReorderSuggestionStatus::Converted]);
    }
}
