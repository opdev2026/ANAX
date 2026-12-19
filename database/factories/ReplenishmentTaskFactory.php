<?php

namespace Database\Factories;

use App\Enums\ReplenishmentTaskStatus;
use App\Models\Location;
use App\Models\Product;
use App\Models\ReplenishmentTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReplenishmentTask>
 */
class ReplenishmentTaskFactory extends Factory
{
    /**
     * @var class-string<ReplenishmentTask>
     */
    protected $model = ReplenishmentTask::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'from_location_id' => Location::factory(),
            'to_location_id' => Location::factory()->pickFace(),
            'qty_base' => 24,
            'status' => ReplenishmentTaskStatus::Open,
        ];
    }

    public function done(): static
    {
        return $this->state(fn (): array => ['status' => ReplenishmentTaskStatus::Done, 'completed_at' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => ReplenishmentTaskStatus::Cancelled]);
    }
}
