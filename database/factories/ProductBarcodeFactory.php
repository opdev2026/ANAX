<?php

namespace Database\Factories;

use App\Enums\BarcodeType;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductBarcode>
 */
class ProductBarcodeFactory extends Factory
{
    /**
     * @var class-string<ProductBarcode>
     */
    protected $model = ProductBarcode::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'product_id' => null,
            'product_variant_id' => null,
            'product_unit_id' => null,
            'barcode' => fake()->unique()->ean13(),
            'type' => BarcodeType::Upc,
            'is_primary' => false,
        ];
    }

    /**
     * Owned by the unit's product (product_id is filled from the unit when left empty).
     */
    public function forUnit(ProductUnit $unit): static
    {
        return $this->state(fn (): array => [
            'product_id' => $unit->product_id,
            'product_unit_id' => $unit->getKey(),
        ]);
    }

    public function primary(): static
    {
        return $this->state(fn (): array => ['is_primary' => true]);
    }

    public function caseCode(): static
    {
        return $this->state(fn (): array => [
            'type' => BarcodeType::CaseCode,
            'barcode' => fake()->unique()->numerify('##############'),
        ]);
    }
}
