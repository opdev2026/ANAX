<?php

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Vendor;
use App\Models\VendorProduct;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * @extends Factory<VendorProduct>
 */
class VendorProductFactory extends Factory
{
    /**
     * @var class-string<VendorProduct>
     */
    protected $model = VendorProduct::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'product_id' => Product::factory()->withUnits(),
            'product_unit_id' => null,
            'vendor_part_number' => fake()->bothify('VPN-####'),
            'case_pack_text' => '12/CS',
            'cost_cents' => 1000,
            'effective_from' => now()->subMonth()->toDateString(),
            'effective_to' => null,
            'is_preferred' => true,
            'min_order_qty' => null,
        ];
    }

    /**
     * Sets the product and the vendor unit to a unit the caller already holds.
     */
    public function forUnit(ProductUnit $unit): static
    {
        return $this->state(fn (): array => [
            'product_id' => $unit->product_id,
            'product_unit_id' => $unit->getKey(),
        ]);
    }

    public function costing(int $costCents, ?Carbon $effectiveFrom = null): static
    {
        return $this->state(fn (): array => [
            'cost_cents' => $costCents,
            'effective_from' => ($effectiveFrom ?? now()->subMonth())->toDateString(),
        ]);
    }

    public function closedOn(Carbon $effectiveTo): static
    {
        return $this->state(fn (): array => ['effective_to' => $effectiveTo->toDateString()]);
    }

    public function notPreferred(): static
    {
        return $this->state(fn (): array => ['is_preferred' => false]);
    }
}
