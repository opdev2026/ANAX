<?php

namespace Database\Factories;

use App\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<TaxCategory>
 */
class TaxCategoryFactory extends Factory
{
    /**
     * @var class-string<TaxCategory>
     */
    protected $model = TaxCategory::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => Str::upper(fake()->unique()->lexify('TAX-????')),
            'name' => fake()->unique()->words(2, true),
            'is_taxable' => true,
            'external_tax_code' => null,
        ];
    }

    public function nonTaxable(): static
    {
        return $this->state(fn (): array => ['is_taxable' => false]);
    }
}
