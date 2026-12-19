<?php

namespace Database\Factories;

use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Transfer;
use App\Models\TransferLine;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TransferLine>
 */
class TransferLineFactory extends Factory
{
    /**
     * @var class-string<TransferLine>
     */
    protected $model = TransferLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'transfer_id' => Transfer::factory(),
            'product_id' => Product::factory(),
            'lot_id' => Lot::factory(),
            'from_location_id' => Location::factory(),
            'to_location_id' => Location::factory(),
            'qty_sent' => 5,
        ];
    }
}
