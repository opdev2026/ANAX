<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseOrderState;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorDeposit;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Money paid to a vendor ahead of goods (spec 05 §2, Deposit). The deposit is stored here; its journal entry (Dr
 * Vendor prepayments) is posted by Phase 13's posting engine, and it is applied to bills in Phase 14.
 */
class VendorDepositService
{
    /**
     * @param  array<string, mixed>  $attributes  amount_cents, paid_on, method, reference, vendor_id, purchase_order_id
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function record(User $actor, array $attributes): VendorDeposit
    {
        Gate::forUser($actor)->authorize('create_vendor_deposit');

        $amount = (int) ($attributes['amount_cents'] ?? 0);

        if ($amount <= 0) {
            throw PurchasingException::amountNotPositive();
        }

        $purchaseOrder = filled($attributes['purchase_order_id'] ?? null)
            ? PurchaseOrder::query()->findOrFail($attributes['purchase_order_id'])
            : null;

        if ($purchaseOrder !== null) {
            $this->assertDepositAllowed($purchaseOrder, $amount);
        }

        return DB::transaction(function () use ($actor, $attributes, $amount, $purchaseOrder): VendorDeposit {
            $deposit = VendorDeposit::query()->create([
                'vendor_id' => $purchaseOrder?->vendor_id ?? $attributes['vendor_id'],
                'purchase_order_id' => $purchaseOrder?->getKey(),
                'amount_cents' => $amount,
                'applied_cents' => 0,
                'paid_on' => $attributes['paid_on'] ?? now()->toDateString(),
                'method' => $attributes['method'],
                'reference' => $attributes['reference'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            $purchaseOrder?->recalculateTotals();

            // Phase 13 posts the journal entry for this deposit through the posting engine.

            return $deposit;
        });
    }

    /**
     * @throws PurchasingException
     */
    private function assertDepositAllowed(PurchaseOrder $purchaseOrder, int $amount): void
    {
        $allowed = [PurchaseOrderState::Approved, PurchaseOrderState::Sent, PurchaseOrderState::PartlyReceived, PurchaseOrderState::Received];

        if (! in_array($purchaseOrder->state, $allowed, true)) {
            throw PurchasingException::depositNotAllowed($purchaseOrder->state->getLabel());
        }

        $alreadyDeposited = (int) VendorDeposit::query()->where('purchase_order_id', $purchaseOrder->getKey())->sum('amount_cents');

        if ($alreadyDeposited + $amount > (int) $purchaseOrder->total_cents) {
            throw PurchasingException::depositExceedsTotal();
        }
    }
}
