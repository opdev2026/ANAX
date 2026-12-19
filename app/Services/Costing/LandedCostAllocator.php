<?php

namespace App\Services\Costing;

use App\Enums\AllocationBasis;
use App\Models\ReceiptLine;
use Illuminate\Support\Collection;

/**
 * Spreads one charge over receipt lines by value, quantity or weight. Shares are rounded to whole cents with the
 * largest-remainder method, so the parts always add up to the charge.
 */
class LandedCostAllocator
{
    /**
     * @param  Collection<int, ReceiptLine>  $lines  Lines with product loaded (weight needs product.weight_lb).
     * @return array<int, int> Amount in cents per receipt line id.
     */
    public function allocate(int $amountCents, AllocationBasis $basis, Collection $lines): array
    {
        $lines = $lines->values();

        if ($lines->isEmpty()) {
            return [];
        }

        $weights = $lines->mapWithKeys(fn (ReceiptLine $line): array => [
            $line->getKey() => $this->weightOf($line, $basis),
        ])->all();

        $total = array_sum($weights);

        if ($total <= 0) {
            $weights = $lines->mapWithKeys(fn (ReceiptLine $line): array => [$line->getKey() => (float) $line->qty_base])->all();
            $total = array_sum($weights);
        }

        if ($total <= 0) {
            $weights = $lines->mapWithKeys(fn (ReceiptLine $line): array => [$line->getKey() => 1.0])->all();
            $total = (float) count($weights);
        }

        $shares = [];
        $remainders = [];
        $allocated = 0;

        foreach ($weights as $lineId => $weight) {
            $exact = $amountCents * $weight / $total;
            $shares[$lineId] = (int) floor($exact);
            $remainders[$lineId] = $exact - floor($exact);
            $allocated += $shares[$lineId];
        }

        $leftover = $amountCents - $allocated;
        arsort($remainders);

        foreach (array_keys($remainders) as $lineId) {
            if ($leftover <= 0) {
                break;
            }

            $shares[$lineId]++;
            $leftover--;
        }

        return $shares;
    }

    private function weightOf(ReceiptLine $line, AllocationBasis $basis): float
    {
        return match ($basis) {
            AllocationBasis::Value => (float) $line->qty_base * (int) $line->unit_cost_cents,
            AllocationBasis::Quantity => (float) $line->qty_base,
            AllocationBasis::Weight => (float) $line->qty_base * (float) ($line->product?->weight_lb ?? 0),
        };
    }
}
