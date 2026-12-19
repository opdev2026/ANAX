<?php

namespace Database\Factories;

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\TaxCategory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * @var class-string<Product>
     */
    protected $model = Product::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(3, true));

        return [
            'sku' => fake()->unique()->bothify('SKU-####-??'),
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('####'),
            'description' => fake()->sentence(),
            'brand_id' => null,
            'category_id' => Category::factory(),
            'tax_category_id' => TaxCategory::factory(),
            'type' => ProductType::Regular,
            'status' => ProductStatus::Draft,
            'is_lot_tracked' => false,
            'is_expiry_tracked' => false,
            'has_variants' => false,
            'is_sold_as_is' => false,
            'is_returnable' => true,
            'is_web_enabled' => false,
            'is_kit' => false,
            'standard_cost_cents' => null,
            'average_cost_cents' => 0,
            'last_cost_cents' => null,
        ];
    }

    /**
     * Active with a standard cost; the price and barcode checks are the caller's job (see ProductService).
     */
    public function active(): static
    {
        return $this->state(fn (): array => [
            'status' => ProductStatus::Active,
            'standard_cost_cents' => 500,
            'activated_at' => now(),
        ]);
    }

    public function withCost(int $cents): static
    {
        return $this->state(fn (): array => ['standard_cost_cents' => $cents]);
    }

    public function withBrand(): static
    {
        return $this->state(fn (): array => ['brand_id' => Brand::factory()]);
    }

    public function webEnabled(): static
    {
        return $this->state(fn (): array => ['is_web_enabled' => true]);
    }

    public function closeout(): static
    {
        return $this->state(fn (): array => [
            'type' => ProductType::Closeout,
            'is_sold_as_is' => true,
        ]);
    }

    public function lotTracked(): static
    {
        return $this->state(fn (): array => [
            'is_lot_tracked' => true,
            'is_expiry_tracked' => true,
            'min_shelf_life_days' => 30,
        ]);
    }

    public function hasVariants(): static
    {
        return $this->state(fn (): array => ['has_variants' => true]);
    }

    /**
     * Creates a piece (base, default sale) and a buyable carton of 24 pieces.
     */
    public function withUnits(): static
    {
        return $this->afterCreating(function (Product $product): void {
            ProductUnit::factory()->for($product)->piece()->defaultSale()->create();
            ProductUnit::factory()->for($product)->carton(24)->buyable()->create();
        });
    }

    /**
     * A kit: assembled from components with a bill of components (Phase 07).
     */
    public function kit(): static
    {
        return $this->state(fn (): array => ['is_kit' => true]);
    }
}
