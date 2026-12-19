<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\ReceiptLine;
use App\Models\ReceiptLineLot;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceiptLineLot>
 */
class ReceiptLineLotFactory extends Factory
{
    /**
     * @var class-string<ReceiptLineLot>
     */
    protected $model = ReceiptLineLot::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'receipt_line_id' => ReceiptLine::factory(),
            'lot_number' => strtoupper(fake()->bothify('LOT-####??')),
            'expires_on' => now()->addYear()->toDateString(),
            'qty_base' => 24,
            'shelf_life_days' => 365,
            'is_below_min_shelf_life' => false,
            'location_id' => Location::factory(),
        ];
    }

    /**
     * Expiry too close to the product's minimum shelf life: the lot is quarantined when confirmed.
     */
    public function belowMinShelfLife(int $shelfLifeDays = 10): static
    {
        return $this->state(fn (): array => [
            'expires_on' => now()->addDays($shelfLifeDays)->toDateString(),
            'shelf_life_days' => $shelfLifeDays,
            'is_below_min_shelf_life' => true,
        ]);
    }
}
