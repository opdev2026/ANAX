<?php

namespace App\Services\Purchasing;

use App\Enums\VendorStatus;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Vendor;
use App\Models\VendorProduct;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Reads what a vendor charges today: the cost row effective on a date, with its quantity breaks. Reads only.
 */
class VendorPriceService
{
    /**
     * Cost per ordered unit for a quantity, from the vendor's effective price row and its quantity breaks. Null when
     * the vendor has no price for that unit.
     */
    public function unitCostFor(Vendor $vendor, Product $product, ProductUnit $unit, float $uomQty, CarbonInterface $on): ?int
    {
        $row = VendorProduct::query()
            ->with('breaks')
            ->where('vendor_id', $vendor->getKey())
            ->where('product_id', $product->getKey())
            ->where('product_unit_id', $unit->getKey())
            ->effectiveOn($on)
            ->orderByDesc('is_preferred')
            ->orderByDesc('effective_from')
            ->first();

        if ($row === null || $row->cost_cents === null) {
            return null;
        }

        $applicable = $row->breaks
            ->filter(fn ($break): bool => (float) $break->min_qty <= $uomQty)
            ->sortByDesc(fn ($break): float => (float) $break->min_qty)
            ->first();

        return (int) ($applicable?->cost_cents ?? $row->cost_cents);
    }

    /**
     * The preferred vendor of each product for today's date, as product id => [vendor id, purchase unit id, minimum
     * order quantity in that unit]. One query for any number of products.
     *
     * @param  list<int>  $productIds
     * @return Collection<int, array{vendor_id: int, product_unit_id: int, min_order_qty: ?float}>
     */
    public function preferredSourcesFor(array $productIds, CarbonInterface $on): Collection
    {
        if ($productIds === []) {
            return collect();
        }

        return VendorProduct::query()
            ->whereIn('product_id', $productIds)
            ->effectiveOn($on)
            ->whereHas('vendor', fn ($vendors) => $vendors->where('status', VendorStatus::Active->value))
            ->orderByDesc('is_preferred')
            ->orderBy('cost_cents')
            ->get(['product_id', 'vendor_id', 'product_unit_id', 'min_order_qty'])
            ->unique('product_id')
            ->mapWithKeys(fn (VendorProduct $row): array => [
                (int) $row->product_id => [
                    'vendor_id' => (int) $row->vendor_id,
                    'product_unit_id' => (int) $row->product_unit_id,
                    'min_order_qty' => $row->min_order_qty === null ? null : (float) $row->min_order_qty,
                ],
            ]);
    }
}
