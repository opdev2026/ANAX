<?php

namespace App\Services\Inventory;

use App\Enums\LocationType;
use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\ProductStockSummary;
use App\Models\StockBalance;
use App\Models\StockMovement;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the product x variant x warehouse read model from stock_balances. Runs inside the move's transaction,
 * after the product row is locked, so two moves of one product cannot interleave their summaries.
 */
class StockSummaryService
{
    public function __construct(private AvailabilityService $availability) {}

    /**
     * Refreshes the warehouses a movement touched (both sides of a transfer between warehouses).
     */
    public function refreshForMovement(StockMovement $movement): void
    {
        $warehouseIds = collect([$movement->warehouse_id])
            ->merge(Location::query()->whereIn('id', array_filter([$movement->from_location_id, $movement->to_location_id]))->pluck('warehouse_id'))
            ->filter()
            ->unique();

        $warehouseIds->each(fn (int $warehouseId) => $this->refresh((int) $movement->product_id, $warehouseId));
    }

    public function refresh(int $productId, int $warehouseId): void
    {
        $totals = $this->totalsByVariant($productId, $warehouseId);
        $available = $this->availableByVariant($productId, $warehouseId);
        $lastMovementAt = StockMovement::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->max('occurred_at');

        ProductStockSummary::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->update(array_fill_keys(
                ['qty_on_hand', 'qty_reserved', 'qty_available', 'qty_quarantine', 'qty_damaged', 'qty_expired', 'qty_in_transit', 'value_cents'],
                0,
            ));

        $totals->each(function (array $row, string $variantKey) use ($productId, $warehouseId, $available, $lastMovementAt): void {
            $variantId = $variantKey === '' ? null : (int) $variantKey;

            $summary = ProductStockSummary::query()
                ->where('product_id', $productId)
                ->where('warehouse_id', $warehouseId)
                ->when($variantId === null, fn ($query) => $query->whereNull('product_variant_id'), fn ($query) => $query->where('product_variant_id', $variantId))
                ->first() ?? new ProductStockSummary;

            $summary->fill([
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'warehouse_id' => $warehouseId,
                ...$row,
                'qty_available' => $available->get($variantKey, 0.0),
                'last_movement_at' => $lastMovementAt,
            ]);
            $summary->save();
        });
    }

    /**
     * Adds (positive) or releases (negative) purchased-but-not-received quantity in one product x variant x warehouse
     * summary. Purchasing calls it on send, receipt, cancel and short close. It does not touch the stock totals.
     */
    public function adjustOnOrder(int $productId, int $warehouseId, ?int $variantId, float $deltaBase): void
    {
        if (abs($deltaBase) < 0.00005) {
            return;
        }

        $summaries = ProductStockSummary::query()
            ->where('product_id', $productId)
            ->where('warehouse_id', $warehouseId)
            ->when($variantId === null, fn ($query) => $query->whereNull('product_variant_id'), fn ($query) => $query->where('product_variant_id', $variantId));

        $updated = (clone $summaries)->update([
            'qty_on_order' => DB::raw(sprintf('COALESCE(qty_on_order, 0) + (%.4F)', $deltaBase)),
        ]);

        if ($updated === 0) {
            ProductStockSummary::query()->create([
                'product_id' => $productId,
                'product_variant_id' => $variantId,
                'warehouse_id' => $warehouseId,
                'qty_on_order' => max(0, round($deltaBase, 4)),
            ]);
        }
    }

    /**
     * One row per variant (null variant keyed as an empty string): on hand, reserved, and the status and transit
     * buckets, and the value at the lot's unit cost.
     *
     * @return Collection<string, array<string, float|int>>
     */
    private function totalsByVariant(int $productId, int $warehouseId): Collection
    {
        return StockBalance::query()
            ->join('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->where('stock_balances.product_id', $productId)
            ->where('stock_balances.warehouse_id', $warehouseId)
            ->groupBy('stock_balances.product_variant_id')
            ->selectRaw(implode(', ', [
                'stock_balances.product_variant_id AS variant_id',
                'COALESCE(SUM(stock_balances.qty_on_hand), 0) AS qty_on_hand',
                'COALESCE(SUM(stock_balances.qty_reserved), 0) AS qty_reserved',
                sprintf('COALESCE(SUM(CASE WHEN stock_balances.status = \'%s\' THEN stock_balances.qty_on_hand ELSE 0 END), 0) AS qty_quarantine_all', StockStatus::Quarantine->value),
                sprintf('COALESCE(SUM(CASE WHEN stock_balances.status = \'%s\' THEN stock_balances.qty_on_hand ELSE 0 END), 0) AS qty_damaged', StockStatus::Damaged->value),
                sprintf('COALESCE(SUM(CASE WHEN stock_balances.status = \'%s\' THEN stock_balances.qty_on_hand ELSE 0 END), 0) AS qty_expired', StockStatus::Expired->value),
                sprintf('COALESCE(SUM(CASE WHEN locations.type = \'%s\' THEN stock_balances.qty_on_hand ELSE 0 END), 0) AS qty_in_transit', LocationType::InTransit->value),
                'COALESCE(SUM(stock_balances.qty_on_hand * lots.unit_cost_cents), 0) AS value_cents',
            ]))
            ->get()
            ->mapWithKeys(fn (StockBalance $row): array => [
                (string) $row->getAttribute('variant_id') => [
                    'qty_on_hand' => round((float) $row->getAttribute('qty_on_hand'), 4),
                    'qty_reserved' => round((float) $row->getAttribute('qty_reserved'), 4),
                    'qty_quarantine' => round((float) $row->getAttribute('qty_quarantine_all'), 4),
                    'qty_damaged' => round((float) $row->getAttribute('qty_damaged'), 4),
                    'qty_expired' => round((float) $row->getAttribute('qty_expired'), 4),
                    'qty_in_transit' => round((float) $row->getAttribute('qty_in_transit'), 4),
                    'value_cents' => (int) round((float) $row->getAttribute('value_cents')),
                ],
            ])
            ->mapWithKeys(fn (array $row, string $key): array => [$key => $row]);
    }

    /**
     * Sellable quantity per variant, from the same rule AvailabilityService uses.
     *
     * @return Collection<string, float>
     */
    private function availableByVariant(int $productId, int $warehouseId): Collection
    {
        return $this->availability->sellableBalances()
            ->where('stock_balances.product_id', $productId)
            ->where('stock_balances.warehouse_id', $warehouseId)
            ->groupBy('stock_balances.product_variant_id')
            ->selectRaw('stock_balances.product_variant_id AS variant_id, COALESCE(SUM(stock_balances.qty_on_hand - stock_balances.qty_reserved), 0) AS qty')
            ->get()
            ->mapWithKeys(fn (StockBalance $row): array => [
                (string) $row->getAttribute('variant_id') => round((float) $row->getAttribute('qty'), 4),
            ]);
    }
}
