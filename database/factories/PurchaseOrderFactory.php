<?php

namespace Database\Factories;

use App\Enums\PurchaseOrderState;
use App\Enums\PurchaseOrderType;
use App\Models\PaymentTerm;
use App\Models\PurchaseOrder;
use App\Models\Vendor;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PurchaseOrder>
 */
class PurchaseOrderFactory extends Factory
{
    /**
     * @var class-string<PurchaseOrder>
     */
    protected $model = PurchaseOrder::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vendor_id' => Vendor::factory(),
            'warehouse_id' => Warehouse::factory(),
            'type' => PurchaseOrderType::Regular,
            'state' => PurchaseOrderState::Draft,
            'order_date' => now()->toDateString(),
            'expected_date' => now()->addDays(14)->toDateString(),
            'payment_term_id' => PaymentTerm::factory(),
            'revision' => 0,
            'subtotal_cents' => 0,
            'charges_cents' => 0,
            'total_cents' => 0,
            'deposit_cents' => 0,
            'received_value_cents' => 0,
            'billed_value_cents' => 0,
        ];
    }

    public function closeout(): static
    {
        return $this->state(fn (): array => ['type' => PurchaseOrderType::Closeout]);
    }

    public function awaitingApproval(): static
    {
        return $this->state(fn (): array => ['state' => PurchaseOrderState::AwaitingApproval]);
    }

    public function approved(): static
    {
        return $this->state(fn (): array => ['state' => PurchaseOrderState::Approved, 'approved_at' => now()]);
    }

    public function sent(): static
    {
        return $this->state(fn (): array => ['state' => PurchaseOrderState::Sent, 'approved_at' => now(), 'sent_at' => now(), 'sent_to' => ['orders@vendor.test']]);
    }

    public function partlyReceived(): static
    {
        return $this->state(fn (): array => ['state' => PurchaseOrderState::PartlyReceived, 'approved_at' => now(), 'sent_at' => now()]);
    }

    public function received(): static
    {
        return $this->state(fn (): array => ['state' => PurchaseOrderState::Received, 'approved_at' => now(), 'sent_at' => now(), 'fully_received_at' => now()]);
    }

    public function closed(): static
    {
        return $this->state(fn (): array => ['state' => PurchaseOrderState::Closed, 'approved_at' => now(), 'sent_at' => now(), 'fully_received_at' => now(), 'closed_at' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (): array => ['state' => PurchaseOrderState::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => 'Vendor cannot supply']);
    }

    public function expectedOn(\DateTimeInterface $date): static
    {
        return $this->state(fn (): array => ['expected_date' => $date->format('Y-m-d')]);
    }
}
