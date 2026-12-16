<?php

namespace App\Services\Vendors;

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorPriceBreak;
use App\Models\VendorProduct;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Vendor cost history: a new cost is a new effective vendor_products row. The row it replaces is closed, never
 * overwritten, so the price history stays complete.
 */
class VendorCostService
{
    /**
     * @param  array{vendor_part_number?: ?string, case_pack_text?: ?string, is_preferred?: bool, min_order_qty?: ?float}  $attributes
     * @param  list<array{min_qty: float|string, cost_cents: int}>  $breaks
     *
     * @throws AuthorizationException
     * @throws VendorException
     */
    public function setCost(
        User $actor,
        Vendor $vendor,
        Product $product,
        ProductUnit $unit,
        int $costCents,
        CarbonInterface $effectiveFrom,
        array $attributes = [],
        array $breaks = [],
    ): VendorProduct {
        Gate::forUser($actor)->authorize('set_vendor_cost');

        if ((int) $unit->product_id !== (int) $product->getKey()) {
            throw VendorException::unitDoesNotBelongToProduct();
        }

        return DB::transaction(function () use ($actor, $vendor, $product, $unit, $costCents, $effectiveFrom, $attributes, $breaks): VendorProduct {
            $openRows = VendorProduct::query()
                ->where('vendor_id', $vendor->getKey())
                ->where('product_id', $product->getKey())
                ->where('product_unit_id', $unit->getKey())
                ->whereNull('effective_to')
                ->lockForUpdate()
                ->get();

            foreach ($openRows as $openRow) {
                if ($openRow->effective_from->gte($effectiveFrom)) {
                    throw VendorException::costDateNotAfterCurrent();
                }

                $openRow->forceFill(['effective_to' => $effectiveFrom->copy()->subDay()->toDateString()])->save();
            }

            $vendorProduct = VendorProduct::query()->create([
                'vendor_id' => $vendor->getKey(),
                'product_id' => $product->getKey(),
                'product_unit_id' => $unit->getKey(),
                'vendor_part_number' => $attributes['vendor_part_number'] ?? null,
                'case_pack_text' => $attributes['case_pack_text'] ?? null,
                'cost_cents' => $costCents,
                'effective_from' => $effectiveFrom->toDateString(),
                'effective_to' => null,
                'is_preferred' => (bool) ($attributes['is_preferred'] ?? false),
                'min_order_qty' => $attributes['min_order_qty'] ?? null,
                'created_by' => $actor->getKey(),
            ]);

            foreach ($breaks as $break) {
                VendorPriceBreak::query()->create([
                    'vendor_product_id' => $vendorProduct->getKey(),
                    'min_qty' => $break['min_qty'],
                    'cost_cents' => $break['cost_cents'],
                ]);
            }

            if ($vendorProduct->is_preferred && $effectiveFrom->lte(now()->startOfDay())) {
                $product->forceFill([
                    'last_cost_cents' => (int) round($costCents / (float) $unit->factor),
                ])->save();
            }

            return $vendorProduct;
        });
    }
}
