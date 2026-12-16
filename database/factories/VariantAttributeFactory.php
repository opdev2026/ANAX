<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\VariantAttribute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VariantAttribute>
 */
class VariantAttributeFactory extends Factory
{
    /**
     * @var class-string<VariantAttribute>
     */
    protected $model = VariantAttribute::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory()->hasVariants(),
            'name' => 'Size',
            'values' => ['S', 'M', 'L'],
            'sort_order' => 0,
        ];
    }

    public function color(): static
    {
        return $this->state(fn (): array => ['name' => 'Color', 'values' => ['Black', 'Navy'], 'sort_order' => 1]);
    }
}
