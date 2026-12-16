<?php

namespace Database\Factories;

use App\Enums\PriceApprovalStatus;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductUnit;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<PriceListItem>
 */
class PriceListItemFactory extends Factory
{
    /**
     * @var class-string<PriceListItem>
     */
    protected $model = PriceListItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'price_list_id' => PriceList::factory()->retail(),
            'product_id' => null,
            'product_variant_id' => null,
            'product_unit_id' => null,
            'price_cents' => 1000,
            'effective_from' => now()->subDay()->toDateString(),
            'effective_to' => null,
            'approval_status' => PriceApprovalStatus::Approved,
        ];
    }

    /**
     * Sets the product and unit from the unit so the row is consistent.
     */
    public function forUnit(ProductUnit $unit): static
    {
        return $this->state(fn (): array => [
            'product_id' => $unit->product_id,
            'product_unit_id' => $unit->getKey(),
        ]);
    }

    public function forList(PriceList $priceList): static
    {
        return $this->state(fn (): array => ['price_list_id' => $priceList->getKey()]);
    }

    public function priced(int $cents): static
    {
        return $this->state(fn (): array => ['price_cents' => $cents]);
    }

    public function pending(): static
    {
        return $this->state(fn (): array => ['approval_status' => PriceApprovalStatus::Pending]);
    }

    public function rejected(): static
    {
        return $this->state(fn (): array => ['approval_status' => PriceApprovalStatus::Rejected]);
    }

    public function effectiveBetween(Carbon $from, ?Carbon $to = null): static
    {
        return $this->state(fn (): array => [
            'effective_from' => $from->toDateString(),
            'effective_to' => $to?->toDateString(),
        ]);
    }

    public function effectiveFrom(Carbon $from): static
    {
        return $this->effectiveBetween($from);
    }

    public function expired(): static
    {
        return $this->effectiveBetween(now()->subMonths(2), now()->subMonth());
    }
}
