<?php

namespace Database\Factories;

use App\Models\Disposal;
use App\Models\DisposalLine;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DisposalLine>
 */
class DisposalLineFactory extends Factory
{
    /**
     * @var class-string<DisposalLine>
     */
    protected $model = DisposalLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'disposal_id' => Disposal::factory(),
            'product_id' => Product::factory(),
            'lot_id' => Lot::factory(),
            'location_id' => Location::factory(),
            'qty_base' => 2,
            'unit_cost_cents' => 500,
            'value_cents' => 1000,
        ];
    }
}
