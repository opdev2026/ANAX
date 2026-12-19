<?php

namespace Database\Factories;

use App\Enums\ReceiptState;
use App\Models\PurchaseOrder;
use App\Models\Receipt;
use App\Models\User;
use App\Models\Vendor;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Receipts normally come from a purchase order: use forPurchaseOrder() so vendor and warehouse match it.
 *
 * @extends Factory<Receipt>
 */
class ReceiptFactory extends Factory
{
    /**
     * @var class-string<Receipt>
     */
    protected $model = Receipt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'vendor_id' => Vendor::factory(),
            'warehouse_id' => Warehouse::factory(),
            'state' => ReceiptState::Draft,
            'vendor_packing_slip' => fake()->bothify('PS-####'),
            'received_at' => now(),
            'received_by' => User::factory(),
            'has_discrepancy' => false,
            'estimated_charges_cents' => 0,
            'actual_charges_cents' => 0,
        ];
    }

    public function forPurchaseOrder(PurchaseOrder $purchaseOrder): static
    {
        return $this->state(fn (): array => [
            'purchase_order_id' => $purchaseOrder->getKey(),
            'vendor_id' => $purchaseOrder->vendor_id,
            'warehouse_id' => $purchaseOrder->warehouse_id,
        ]);
    }

    public function confirmed(): static
    {
        return $this->state(fn (): array => [
            'state' => ReceiptState::Confirmed,
            'confirmed_at' => now(),
        ]);
    }

    public function voided(): static
    {
        return $this->state(fn (): array => [
            'state' => ReceiptState::Voided,
            'confirmed_at' => now(),
            'voided_at' => now(),
            'void_reason' => 'Entered in error',
        ]);
    }
}
