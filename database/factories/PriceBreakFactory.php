<?php

namespace Database\Factories;

use App\Models\PriceBreak;
use App\Models\PriceListItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PriceBreak>
 */
class PriceBreakFactory extends Factory
{
    /**
     * @var class-string<PriceBreak>
     */
    protected $model = PriceBreak::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'price_list_item_id' => PriceListItem::factory(),
            'min_qty' => 12,
            'price_cents' => 900,
        ];
    }

    public function from(float $minQty, int $priceCents): static
    {
        return $this->state(fn (): array => ['min_qty' => $minQty, 'price_cents' => $priceCents]);
    }
}
