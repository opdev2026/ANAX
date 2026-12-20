<?php

namespace Database\Factories;

use App\Models\Lot;
use App\Models\LotMarkdown;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LotMarkdown>
 */
class LotMarkdownFactory extends Factory
{
    /**
     * @var class-string<LotMarkdown>
     */
    protected $model = LotMarkdown::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lot_id' => Lot::factory(),
            'markdown_rule_id' => null,
            'previous_price_cents' => 1000,
            'new_price_cents' => 800,
            'discount_percent' => 20,
            'effective_from' => now()->subHour(),
            'effective_to' => null,
            'applied_by' => null,
        ];
    }

    public function ended(): static
    {
        return $this->state(fn (): array => ['effective_to' => now()->subMinute()]);
    }

    public function scheduled(): static
    {
        return $this->state(fn (): array => ['effective_from' => now()->addDay()]);
    }
}
