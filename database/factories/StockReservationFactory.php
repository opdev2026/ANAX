<?php

namespace Database\Factories;

use App\Models\StockReservation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockReservation>
 */
class StockReservationFactory extends Factory
{
    /**
     * @var class-string<StockReservation>
     */
    protected $model = StockReservation::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'qty' => 1,
            'status' => StockReservation::STATUS_ACTIVE,
        ];
    }
}
