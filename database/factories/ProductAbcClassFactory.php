<?php

namespace Database\Factories;

use App\Enums\AbcClass;
use App\Models\Product;
use App\Models\ProductAbcClass;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductAbcClass>
 */
class ProductAbcClassFactory extends Factory
{
    /**
     * @var class-string<ProductAbcClass>
     */
    protected $model = ProductAbcClass::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'warehouse_id' => Warehouse::factory(),
            'abc_class' => AbcClass::C,
            'annual_value_cents' => 0,
            'computed_at' => now(),
        ];
    }

    public function ofClass(AbcClass $class): static
    {
        return $this->state(fn (): array => ['abc_class' => $class]);
    }
}
