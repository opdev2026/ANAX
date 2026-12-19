<?php

namespace Database\Factories;

use App\Models\PurchaseOrder;
use App\Models\Vendor;
use App\Models\VendorDeposit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<VendorDeposit>
 */
class VendorDepositFactory extends Factory
{
    /**
     * @var class-string<VendorDeposit>
     */
    protected $model = VendorDeposit::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'purchase_order_id' => null,
            'amount_cents' => 50000,
            'applied_cents' => 0,
            'paid_on' => now()->toDateString(),
            'method' => 'ach',
            'reference' => fake()->bothify('REF-####'),
        ];
    }

    public function forPurchaseOrder(PurchaseOrder $purchaseOrder): static
    {
        return $this->state(fn (): array => ['vendor_id' => $purchaseOrder->vendor_id, 'purchase_order_id' => $purchaseOrder->getKey()]);
    }
}
