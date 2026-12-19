<?php

namespace App\Services\Purchasing;

use App\Enums\AllocationBasis;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use Illuminate\Support\Collection;

/**
 * Renders a purchase order as print-friendly HTML (resources/views/pdf/purchase-order.blade.php). The same HTML is the
 * body of the vendor email and is attached to it. A real PDF needs a PDF package, which is not installed yet.
 */
class PurchaseOrderDocumentRenderer
{
    public function render(PurchaseOrder $purchaseOrder): string
    {
        $purchaseOrder->loadMissing(['vendor', 'warehouse', 'paymentTerm', 'lines.product', 'lines.unit.unitOfMeasure', 'charges.vendor']);

        return view('pdf.purchase-order', [
            'purchaseOrder' => $purchaseOrder,
            'landedCostPerLine' => $this->allocateCharges($purchaseOrder),
        ])->render();
    }

    /**
     * Each line's share of the PO charges, keyed by line id, for the landed-cost preview. Value, quantity and weight
     * bases are supported. Lines with no value, quantity or weight to allocate on get nothing for that charge.
     *
     * @return array<int, int> line id => allocated cents
     */
    public function allocateCharges(PurchaseOrder $purchaseOrder): array
    {
        $purchaseOrder->loadMissing(['lines.product', 'charges']);

        $lines = $purchaseOrder->lines;
        $allocated = $lines->mapWithKeys(fn (PurchaseOrderLine $line): array => [$line->getKey() => 0])->all();

        foreach ($purchaseOrder->charges as $charge) {
            $weights = $lines->mapWithKeys(fn (PurchaseOrderLine $line): array => [
                $line->getKey() => $this->weightFor($line, $charge->allocation_basis),
            ]);

            $allocated = $this->spread((int) $charge->estimated_cents, $weights, $allocated);
        }

        return $allocated;
    }

    private function weightFor(PurchaseOrderLine $line, AllocationBasis $basis): float
    {
        return match ($basis) {
            AllocationBasis::Value => (float) $line->line_total_cents,
            AllocationBasis::Quantity => (float) $line->qty_base,
            AllocationBasis::Weight => (float) $line->qty_base * (float) ($line->product?->weight_lb ?? 0),
        };
    }

    /**
     * Splits an amount by weight, rounding to cents and giving any remainder to the heaviest line.
     *
     * @param  Collection<int, float>  $weights
     * @param  array<int, int>  $allocated
     * @return array<int, int>
     */
    private function spread(int $amount, Collection $weights, array $allocated): array
    {
        $total = $weights->sum();

        if ($amount === 0 || $total <= 0) {
            return $allocated;
        }

        $heaviest = $weights->sort()->keys()->last();
        $others = 0;

        foreach ($weights as $lineId => $weight) {
            if ($lineId === $heaviest) {
                continue;
            }

            $share = (int) round($amount * $weight / $total);
            $allocated[$lineId] += $share;
            $others += $share;
        }

        $allocated[$heaviest] += $amount - $others;

        return $allocated;
    }
}
