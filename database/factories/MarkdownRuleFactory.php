<?php

namespace Database\Factories;

use App\Enums\MarkdownTrigger;
use App\Models\Category;
use App\Models\MarkdownRule;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MarkdownRule>
 */
class MarkdownRuleFactory extends Factory
{
    /**
     * @var class-string<MarkdownRule>
     */
    protected $model = MarkdownRule::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(2, true),
            'category_id' => Category::factory(),
            'product_id' => null,
            'applies_to_type' => null,
            'trigger' => MarkdownTrigger::DaysToExpiry,
            'threshold_days' => 90,
            'discount_percent' => 20,
            'move_to_closeout' => false,
            'is_active' => true,
        ];
    }

    /**
     * Scope to one product (the category is cleared, as the form does).
     */
    public function forProduct(Product $product): static
    {
        return $this->state(fn (): array => ['product_id' => $product->getKey(), 'category_id' => null]);
    }

    public function forCategory(Category $category): static
    {
        return $this->state(fn (): array => ['category_id' => $category->getKey(), 'product_id' => null]);
    }

    /**
     * Scope by product type instead of category or product.
     */
    public function forType(string $type): static
    {
        return $this->state(fn (): array => ['category_id' => null, 'applies_to_type' => $type]);
    }

    public function daysInStock(int $days = 60, float $percent = 10): static
    {
        return $this->state(fn (): array => [
            'trigger' => MarkdownTrigger::DaysInStock,
            'threshold_days' => $days,
            'discount_percent' => $percent,
        ]);
    }

    public function moveToCloseout(): static
    {
        return $this->state(fn (): array => ['move_to_closeout' => true]);
    }
}
