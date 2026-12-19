<?php

namespace Database\Factories;

use App\Enums\CountLineStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCountLine>
 */
class StockCountLineFactory extends Factory
{
    /**
     * @var class-string<StockCountLine>
     */
    protected $model = StockCountLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stock_count_id' => StockCount::factory(),
            'location_id' => Location::factory(),
            'product_id' => Product::factory(),
            'expected_qty' => 10,
            'unit_cost_cents' => 500,
            'status' => CountLineStatus::Pending,
            'is_unexpected' => false,
        ];
    }

    /**
     * Counted once by someone, not yet final.
     */
    public function counted(float $countedQty = 10, ?User $counter = null): static
    {
        return $this->state(fn (): array => [
            'counted_qty' => $countedQty,
            'counted_by' => ($counter ?? User::factory()->create())->getKey(),
            'counted_at' => now(),
            'status' => CountLineStatus::Counted,
        ]);
    }

    /**
     * Flagged for a second count by someone other than the first counter.
     */
    public function needsRecount(float $countedQty = 3, ?User $counter = null): static
    {
        return $this->counted($countedQty, $counter)->state(fn (): array => ['status' => CountLineStatus::Recount]);
    }

    public function final(float $finalQty = 10): static
    {
        return $this->state(fn (): array => [
            'final_qty' => $finalQty,
            'status' => CountLineStatus::Final,
        ]);
    }

    public function unexpected(): static
    {
        return $this->state(fn (): array => ['is_unexpected' => true, 'expected_qty' => 0]);
    }
}
