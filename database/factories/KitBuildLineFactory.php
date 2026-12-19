<?php

namespace Database\Factories;

use App\Models\KitBuild;
use App\Models\KitBuildLine;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KitBuildLine>
 */
class KitBuildLineFactory extends Factory
{
    /**
     * @var class-string<KitBuildLine>
     */
    protected $model = KitBuildLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kit_build_id' => KitBuild::factory(),
            'component_product_id' => Product::factory(),
            'lot_id' => Lot::factory(),
            'location_id' => Location::factory(),
            'qty_base' => 2,
            'unit_cost_cents' => 500,
        ];
    }
}
