<?php

namespace Database\Factories;

use App\Models\StockCount;
use App\Models\StockCountAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockCountAssignment>
 */
class StockCountAssignmentFactory extends Factory
{
    /**
     * @var class-string<StockCountAssignment>
     */
    protected $model = StockCountAssignment::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stock_count_id' => StockCount::factory(),
            'user_id' => User::factory(),
            'zone_id' => null,
            'location_id' => null,
        ];
    }
}
