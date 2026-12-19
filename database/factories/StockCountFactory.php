<?php

namespace Database\Factories;

use App\Enums\StockCountState;
use App\Enums\StockCountType;
use App\Models\StockCount;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCount>
 */
class StockCountFactory extends Factory
{
    /**
     * @var class-string<StockCount>
     */
    protected $model = StockCount::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'warehouse_id' => Warehouse::factory(),
            'type' => StockCountType::Full,
            'state' => StockCountState::Scheduled,
            'scope' => ['zones' => [], 'categories' => [], 'abc' => [], 'locations' => [], 'products' => []],
            'is_blind' => true,
            'freeze_movements' => false,
            'scheduled_for' => now()->toDateString(),
            'total_variance_value_cents' => 0,
            'created_by' => User::factory(),
        ];
    }

    public function cycle(): static
    {
        return $this->state(fn (): array => ['type' => StockCountType::Cycle]);
    }

    public function opening(): static
    {
        return $this->state(fn (): array => ['type' => StockCountType::Opening]);
    }

    public function frozen(): static
    {
        return $this->state(fn (): array => ['freeze_movements' => true]);
    }

    public function counting(): static
    {
        return $this->state(fn (): array => ['state' => StockCountState::Counting, 'started_at' => now()]);
    }

    public function review(): static
    {
        return $this->state(fn (): array => ['state' => StockCountState::Review, 'started_at' => now(), 'review_at' => now()]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['state' => StockCountState::Approved, 'started_at' => now(), 'review_at' => now(), 'approved_at' => now()]);
    }

    public function posted(): static
    {
        return $this->state(fn (): array => ['state' => StockCountState::Posted, 'started_at' => now(), 'review_at' => now(), 'approved_at' => now(), 'posted_at' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['state' => StockCountState::Cancelled]);
    }
}
