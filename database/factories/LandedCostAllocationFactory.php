<?php

namespace Database\Factories;

use App\Enums\AllocationBasis;
use App\Enums\LandedCostAllocationType;
use App\Models\LandedCostAllocation;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LandedCostAllocation>
 */
class LandedCostAllocationFactory extends Factory
{
    /**
     * @var class-string<LandedCostAllocation>
     */
    protected $model = LandedCostAllocation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'receipt_id' => Receipt::factory(),
            'receipt_line_id' => ReceiptLine::factory(),
            'type' => LandedCostAllocationType::Estimate,
            'basis' => AllocationBasis::Value,
            'amount_cents' => 0,
            'per_base_unit_cents' => 0,
            'is_superseded' => false,
            'cogs_adjustment_cents' => 0,
            'inventory_adjustment_cents' => 0,
        ];
    }

    public function actual(): static
    {
        return $this->state(fn (): array => ['type' => LandedCostAllocationType::Actual]);
    }

    public function superseded(): static
    {
        return $this->state(fn (): array => ['is_superseded' => true]);
    }
}
