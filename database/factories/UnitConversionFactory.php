<?php

namespace Database\Factories;

use App\Enums\UnitConversionType;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\UnitConversion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<UnitConversion>
 */
class UnitConversionFactory extends Factory
{
    /**
     * @var class-string<UnitConversion>
     */
    protected $model = UnitConversion::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => UnitConversionType::Break,
            'product_id' => Product::factory(),
            'lot_id' => Lot::factory(),
            'location_id' => Location::factory(),
            'from_unit_id' => ProductUnit::factory(),
            'from_uom_qty' => 1,
            'to_unit_id' => ProductUnit::factory(),
            'to_uom_qty' => 24,
        ];
    }

    public function repack(): static
    {
        return $this->state(fn (): array => ['type' => UnitConversionType::Repack]);
    }
}
