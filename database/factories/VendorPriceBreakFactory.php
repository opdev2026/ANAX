<?php

namespace Database\Factories;

use App\Models\VendorPriceBreak;
use App\Models\VendorProduct;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorPriceBreak>
 */
class VendorPriceBreakFactory extends Factory
{
    /**
     * @var class-string<VendorPriceBreak>
     */
    protected $model = VendorPriceBreak::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_product_id' => VendorProduct::factory(),
            'min_qty' => 10,
            'cost_cents' => 900,
        ];
    }
}
