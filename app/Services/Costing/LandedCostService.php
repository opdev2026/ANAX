<?php

namespace App\Services\Costing;

use App\Enums\AllocationBasis;
use App\Enums\LandedCostAllocationType;
use App\Enums\ReceiptLineOutcome;
use App\Enums\ReceiptState;
use App\Models\LandedCostAllocation;
use App\Models\Lot;
use App\Models\PurchaseOrderCharge;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\ReceiptLineLot;
use App\Models\StockBalance;
use App\Services\Inventory\CostingService;
use App\Services\Receiving\ReceivingException;
use Illuminate\Support\Facades\DB;

/**
 * Landed cost: estimates from the PO at receipt, replaced by actual bills later (Phase 14 calls
 * applyActualLandedCost). Lot unit costs follow the allocations; stock already issued takes its share as a COGS
 * adjustment, and the rest moves the product average.
 */
class LandedCostService
{
    public function __construct(
        private LandedCostAllocator $allocator,
        private CostingService $costing,
    ) {}

    /**
     * Spreads each PO charge over the receipt's lines as an estimate. A charge is earned in proportion to the goods
     * received: the receipt's share of the order's goods value at ordered cost.
     */
    public function allocateEstimates(Receipt $receipt): void
    {
        $receipt->loadMissing(['purchaseOrder.charges', 'lines.product', 'lines.lots']);

        $lines = $receipt->lines->filter(fn (ReceiptLine $line): bool => $line->outcome !== ReceiptLineOutcome::SetAside)->values();
        $goodsValue = $lines->sum(fn (ReceiptLine $line): int => (int) round((float) $line->qty_base * (int) $line->unit_cost_cents));
        $orderSubtotal = (int) $receipt->purchaseOrder->subtotal_cents;
        $share = $orderSubtotal > 0 ? min(1.0, $goodsValue / $orderSubtotal) : 0.0;

        $estimatedTotal = 0;

        foreach ($receipt->purchaseOrder->charges as $charge) {
            $amount = (int) round((int) $charge->estimated_cents * $share);

            if ($amount <= 0) {
                continue;
            }

            $basis = $charge->allocation_basis ?? AllocationBasis::Value;

            foreach ($this->allocator->allocate($amount, $basis, $lines) as $lineId => $lineAmount) {
                $line = $lines->firstWhere('id', $lineId);

                LandedCostAllocation::query()->create([
                    'receipt_id' => $receipt->getKey(),
                    'receipt_line_id' => $lineId,
                    'purchase_order_charge_id' => $charge->getKey(),
                    'type' => LandedCostAllocationType::Estimate,
                    'basis' => $basis,
                    'amount_cents' => $lineAmount,
                    'per_base_unit_cents' => $this->perBaseUnit($lineAmount, (float) $line->qty_base),
                    'is_superseded' => false,
                ]);
            }

            $estimatedTotal += $amount;
        }

        foreach ($lines as $line) {
            $this->refreshLotCosts($line);
        }

        $receipt->forceFill(['estimated_charges_cents' => $estimatedTotal])->save();
    }

    /**
     * Replaces the estimate of one PO charge on a confirmed receipt with its actual bill amount. Lot unit costs are
     * recalculated from the allocations. The part of each line's change that belongs to stock already issued is
     * returned as a COGS adjustment; the rest adjusts the product average. Nothing is posted to the ledger here.
     *
     * @return array{actual_cents: int, delta_cents: int, cogs_adjustment_cents: int, inventory_adjustment_cents: int}
     *
     * @throws ReceivingException
     */
    public function applyActualLandedCost(Receipt $receipt, PurchaseOrderCharge $charge, int $actualCents, ?int $vendorBillLineId = null): array
    {
        if ($actualCents < 0) {
            throw ReceivingException::quantityNotPositive();
        }

        return DB::transaction(function () use ($receipt, $charge, $actualCents, $vendorBillLineId): array {
            $locked = Receipt::query()->whereKey($receipt->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== ReceiptState::Confirmed) {
                throw ReceivingException::receiptNotConfirmed();
            }

            $locked->loadMissing(['lines.product', 'lines.lots']);
            $lines = $locked->lines->filter(fn (ReceiptLine $line): bool => $line->outcome !== ReceiptLineOutcome::SetAside)->values();

            $estimateByLine = LandedCostAllocation::query()
                ->where('receipt_id', $locked->getKey())
                ->where('purchase_order_charge_id', $charge->getKey())
                ->where('type', LandedCostAllocationType::Estimate->value)
                ->where('is_superseded', false)
                ->get()
                ->groupBy('receipt_line_id')
                ->map(fn ($rows): int => (int) $rows->sum('amount_cents'))
                ->all();

            LandedCostAllocation::query()
                ->where('receipt_id', $locked->getKey())
                ->where('purchase_order_charge_id', $charge->getKey())
                ->where('type', LandedCostAllocationType::Estimate->value)
                ->update(['is_superseded' => true]);

            $actualByLine = $this->allocator->allocate($actualCents, $charge->allocation_basis ?? AllocationBasis::Value, $lines);

            $totals = ['actual_cents' => $actualCents, 'delta_cents' => 0, 'cogs_adjustment_cents' => 0, 'inventory_adjustment_cents' => 0];

            foreach ($lines as $line) {
                $lineId = $line->getKey();
                $actual = $actualByLine[$lineId] ?? 0;
                $delta = $actual - ($estimateByLine[$lineId] ?? 0);
                [$cogs, $inventory] = $this->splitByIssued($line, $delta);

                LandedCostAllocation::query()->create([
                    'receipt_id' => $locked->getKey(),
                    'receipt_line_id' => $lineId,
                    'purchase_order_charge_id' => $charge->getKey(),
                    'vendor_bill_line_id' => $vendorBillLineId,
                    'type' => LandedCostAllocationType::Actual,
                    'basis' => $charge->allocation_basis ?? AllocationBasis::Value,
                    'amount_cents' => $actual,
                    'per_base_unit_cents' => $this->perBaseUnit($actual, (float) $line->qty_base),
                    'is_superseded' => false,
                    'cogs_adjustment_cents' => $cogs,
                    'inventory_adjustment_cents' => $inventory,
                ]);

                $this->refreshLotCosts($line);

                if ($inventory !== 0 && $line->product !== null) {
                    $this->costing->applyLandedCostAdjustment($line->product, $inventory);
                }

                $totals['delta_cents'] += $delta;
                $totals['cogs_adjustment_cents'] += $cogs;
                $totals['inventory_adjustment_cents'] += $inventory;
            }

            $locked->forceFill([
                'actual_charges_cents' => (int) $locked->actual_charges_cents + $actualCents,
            ])->save();

            return $totals;
        });
    }

    /**
     * Splits a change in a line's landed cost into the part for stock already issued (COGS) and the part for stock
     * still on hand (inventory). The issued share is the lot quantity no longer on hand.
     *
     * @return array{0: int, 1: int}
     */
    private function splitByIssued(ReceiptLine $line, int $delta): array
    {
        $received = (float) $line->lots->sum(fn (ReceiptLineLot $row): float => (float) $row->qty_base);

        if ($delta === 0 || $received <= 0) {
            return [0, $delta];
        }

        $onHand = $line->lots->sum(function (ReceiptLineLot $row): float {
            if ($row->lot_id === null) {
                return 0.0;
            }

            return (float) StockBalance::query()->where('lot_id', $row->lot_id)->sum('qty_on_hand');
        });

        $issued = max(0.0, $received - (float) $onHand);
        $cogs = (int) round($delta * min(1.0, $issued / $received));

        return [$cogs, $delta - $cogs];
    }

    /**
     * Sets each lot's unit cost to the line's cost plus the landed charges currently allocated to it.
     */
    private function refreshLotCosts(ReceiptLine $line): void
    {
        $allocated = (int) LandedCostAllocation::query()
            ->where('receipt_line_id', $line->getKey())
            ->where('is_superseded', false)
            ->sum('amount_cents');

        $landedPerUnit = $this->perBaseUnit($allocated, (float) $line->qty_base);
        $unitCost = (int) $line->unit_cost_cents + $landedPerUnit;

        $lotIds = $line->lots->pluck('lot_id')->filter()->all();

        if ($lotIds !== []) {
            Lot::query()->whereIn('id', $lotIds)->update(['unit_cost_cents' => $unitCost]);
        }
    }

    private function perBaseUnit(int $amountCents, float $qtyBase): int
    {
        return $qtyBase > 0 ? (int) round($amountCents / $qtyBase) : 0;
    }
}
