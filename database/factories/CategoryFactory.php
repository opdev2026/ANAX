<?php

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    /**
     * @var class-string<Category>
     */
    protected $model = Category::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = Str::title(fake()->unique()->words(2, true));

        return [
            'parent_id' => null,
            'name' => $name,
            'slug' => Str::slug($name).'-'.fake()->unique()->numerify('###'),
            'description' => fake()->sentence(),
            'expiry_short_dated_days' => null,
            'expiry_closeout_days' => null,
            'expiry_alert_days' => null,
            'is_web_visible' => true,
            'sort_order' => 0,
        ];
    }

    public function child(Category $parent): static
    {
        return $this->state(fn (): array => ['parent_id' => $parent->getKey()]);
    }

    public function webHidden(): static
    {
        return $this->state(fn (): array => ['is_web_visible' => false]);
    }

    public function withExpiryThresholds(): static
    {
        return $this->state(fn (): array => [
            'expiry_short_dated_days' => 90,
            'expiry_closeout_days' => 60,
            'expiry_alert_days' => [90, 60, 30],
        ]);
    }
}
