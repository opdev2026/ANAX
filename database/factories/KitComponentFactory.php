<?php

namespace Database\Factories;

use App\Models\KitComponent;
use App\Models\Product;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<KitComponent>
 */
class KitComponentFactory extends Factory
{
    /**
     * @var class-string<KitComponent>
     */
    protected $model = KitComponent::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kit_product_id' => Product::factory()->kit(),
            'component_product_id' => Product::factory(),
            'component_unit_id' => ProductUnit::factory(),
            'qty' => 2,
        ];
    }
}
