<?php

namespace Database\Factories;

use App\Enums\AdjustmentState;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockAdjustment>
 */
class StockAdjustmentFactory extends Factory
{
    /**
     * @var class-string<StockAdjustment>
     */
    protected $model = StockAdjustment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'state' => AdjustmentState::Draft,
            'total_value_cents' => 0,
            'requested_by' => User::factory(),
            'created_by' => User::factory(),
        ];
    }

    public function pendingApproval(): static
    {
        return $this->state(fn (): array => ['state' => AdjustmentState::PendingApproval]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['state' => AdjustmentState::Approved, 'approved_at' => now()]);
    }

    public function posted(): static
    {
        return $this->state(fn (): array => ['state' => AdjustmentState::Posted, 'approved_at' => now(), 'posted_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => ['state' => AdjustmentState::Rejected]);
    }
}
