<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\Recall;
use App\Models\RecallLot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RecallLot>
 */
class RecallLotFactory extends Factory
{
    /**
     * @var class-string<RecallLot>
     */
    protected $model = RecallLot::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'recall_id' => Recall::factory(),
            'lot_id' => Lot::factory(),
        ];
    }
}
