<?php

namespace Database\Factories;

use App\Enums\PutawayTaskStatus;
use App\Models\Location;
use App\Models\PutawayTask;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PutawayTask>
 */
class PutawayTaskFactory extends Factory
{
    /**
     * @var class-string<PutawayTask>
     */
    protected $model = PutawayTask::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'from_location_id' => Location::factory(),
            'qty_base' => 24,
            'status' => PutawayTaskStatus::Pending,
        ];
    }

    public function done(): static
    {
        return $this->state(fn (): array => [
            'status' => PutawayTaskStatus::Done,
            'completed_at' => now(),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['status' => PutawayTaskStatus::Cancelled]);
    }
}
