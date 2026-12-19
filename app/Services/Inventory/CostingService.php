<?php

namespace App\Services\Inventory;

use App\Enums\CostingMethod;
use App\Models\Lot;
use App\Models\Product;
use App\Models\StockBalance;
use App\Settings\InventorySettings;

/**
 * Valuation. The product's average cost is kept on every receipt (weighted average of on-hand stock and the new
 * receipt). An issue is costed at that average, or at the lot's own cost when the costing method is FIFO.
 */
class CostingService
{
    public function __construct(private InventorySettings $settings) {}

    public function method(): CostingMethod
    {
        return CostingMethod::tryFrom($this->settings->costing_method) ?? CostingMethod::WeightedAverage;
    }

    public function isLocked(): bool
    {
        return (bool) $this->settings->costing_locked;
    }

    /**
     * Called by the first receipt: after this the costing method cannot change.
     */
    public function markCostingLocked(): void
    {
        if ($this->isLocked()) {
            return;
        }

        $this->settings->costing_locked = true;
        $this->settings->save();
    }

    /**
     * @throws InventoryException when stock has been received
     */
    public function changeMethod(CostingMethod $method): void
    {
        if ($this->isLocked()) {
            throw InventoryException::costingLocked();
        }

        $this->settings->costing_method = $method->value;
        $this->settings->save();
    }

    /**
     * Recalculates the product average after a receipt of $qty at $unitCostCents, using the on-hand quantity that
     * exists before the receipt is added to balances:
     * (oldQty * oldCost + newQty * newCost) / (oldQty + newQty).
     */
    public function applyReceipt(Product $product, float $qty, int $unitCostCents): void
    {
        $onHand = (float) StockBalance::query()
            ->where('product_id', $product->getKey())
            ->sum('qty_on_hand');

        $previousAverage = (int) $product->average_cost_cents;

        $average = $onHand <= 0
            ? $unitCostCents
            : (int) round(($onHand * $previousAverage + $qty * $unitCostCents) / ($onHand + $qty));

        $product->forceFill(['average_cost_cents' => $average])->save();
    }

    /**
     * Takes a reversed receipt of $qty at $unitCostCents back out of the product average, using the on-hand
     * quantity before the reversal removes it: (onHand * avg - qty * cost) / (onHand - qty). When nothing is left
     * the average is kept, so the next receipt starts from the last known cost.
     */
    public function applyReceiptReversal(Product $product, float $qty, int $unitCostCents): void
    {
        $onHand = (float) StockBalance::query()
            ->where('product_id', $product->getKey())
            ->sum('qty_on_hand');

        $remaining = $onHand - $qty;

        if ($remaining <= 0) {
            return;
        }

        $average = (int) round(($onHand * (int) $product->average_cost_cents - $qty * $unitCostCents) / $remaining);

        $product->forceFill(['average_cost_cents' => max(0, $average)])->save();
    }

    /**
     * Moves the product average by a landed-cost change that applies to stock still on hand (Phase 06 actual landed
     * cost). The change is spread over the on-hand quantity; the part already issued is not part of it.
     */
    public function applyLandedCostAdjustment(Product $product, int $inventoryAdjustmentCents): void
    {
        $onHand = (float) StockBalance::query()
            ->where('product_id', $product->getKey())
            ->sum('qty_on_hand');

        if ($onHand <= 0 || $inventoryAdjustmentCents === 0) {
            return;
        }

        $average = (int) round((int) $product->average_cost_cents + $inventoryAdjustmentCents / $onHand);

        $product->forceFill(['average_cost_cents' => max(0, $average)])->save();
    }

    /**
     * Unit cost (per base unit) an issue from this lot is valued at.
     */
    public function unitCostForIssue(Product $product, Lot $lot): int
    {
        if ($this->method() === CostingMethod::Fifo) {
            return (int) $lot->unit_cost_cents;
        }

        return (int) $product->average_cost_cents;
    }
}
