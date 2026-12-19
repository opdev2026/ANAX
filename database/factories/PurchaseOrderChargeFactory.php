<?php

namespace Database\Factories;

use App\Enums\AllocationBasis;
use App\Enums\ChargeType;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderCharge;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrderCharge>
 */
class PurchaseOrderChargeFactory extends Factory
{
    /**
     * @var class-string<PurchaseOrderCharge>
     */
    protected $model = PurchaseOrderCharge::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'purchase_order_id' => PurchaseOrder::factory(),
            'type' => ChargeType::Freight,
            'description' => 'Ocean freight',
            'estimated_cents' => 25000,
            'allocation_basis' => AllocationBasis::Value,
        ];
    }

    public function duty(): static
    {
        return $this->state(fn (): array => ['type' => ChargeType::Duty, 'description' => 'Import duty']);
    }

    public function byQuantity(): static
    {
        return $this->state(fn (): array => ['allocation_basis' => AllocationBasis::Quantity]);
    }
}
