<?php

namespace App\Services\Inventory;

use App\Enums\LocationType;
use App\Enums\LotStage;
use App\Enums\StockStatus;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Available-to-promise. One pool for phone, counter and online orders: on hand minus reserved, counting only
 * available stock in sellable locations, from lots that are sellable (not on hold, not expired, sellable stage).
 */
class AvailabilityService
{
    /**
     * Balance rows that count as sellable stock, with the lot and location joins they depend on. Shared by
     * availability, reservation and the stock summary so the rule is written once.
     *
     * @return Builder<StockBalance>
     */
    public function sellableBalances(): Builder
    {
        $today = CarbonImmutable::now()->toDateString();

        return StockBalance::query()
            ->join('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->leftJoin('zones', 'zones.id', '=', 'locations.zone_id')
            ->where('stock_balances.status', StockStatus::Available->value)
            ->where('locations.allowed_status', StockStatus::Available->value)
            ->whereIn('locations.type', array_map(fn (LocationType $type): string => $type->value, LocationType::sellable()))
            ->where('locations.is_active', true)
            ->where('locations.is_frozen', false)
            ->where(fn (Builder $notFrozenZone) => $notFrozenZone->whereNull('zones.is_frozen')->orWhere('zones.is_frozen', false))
            ->whereIn('lots.stage', [LotStage::Available->value, LotStage::ShortDated->value, LotStage::Closeout->value])
            ->where(fn (Builder $notOnHold) => $notOnHold->whereNull('lots.is_on_hold')->orWhere('lots.is_on_hold', false))
            ->where(fn (Builder $notExpired) => $notExpired->whereNull('lots.expires_on')->orWhereDate('lots.expires_on', '>=', $today));
    }

    /**
     * Sellable quantity in base units. Optional filters narrow it by variant, warehouse, and a minimum remaining
     * shelf life in days (lots without an expiry date always pass).
     */
    public function availableQuantity(
        Product $product,
        ?ProductVariant $variant = null,
        ?Warehouse $warehouse = null,
        ?int $minShelfLifeDays = null,
    ): float {
        $query = $this->sellableBalances()
            ->where('stock_balances.product_id', $product->getKey())
            ->when($variant !== null, fn (Builder $query) => $query->where('stock_balances.product_variant_id', $variant?->getKey()))
            ->when($warehouse !== null, fn (Builder $query) => $query->where('stock_balances.warehouse_id', $warehouse?->getKey()))
            ->when($minShelfLifeDays !== null && $minShelfLifeDays > 0, fn (Builder $query) => $query->where(
                fn (Builder $longEnough) => $longEnough
                    ->whereNull('lots.expires_on')
                    ->orWhereDate('lots.expires_on', '>=', CarbonImmutable::now()->addDays((int) $minShelfLifeDays)->toDateString()),
            ));

        return round((float) $query->selectRaw('COALESCE(SUM(stock_balances.qty_on_hand - stock_balances.qty_reserved), 0) AS available')->value('available'), 4);
    }

    /**
     * Whole units of the given unit that can be sold (available pieces divided by the unit's factor, rounded down).
     */
    public function availableInUnit(Product $product, ProductUnit $unit, ?int $minShelfLifeDays = null): int
    {
        $factor = (float) $unit->factor;

        if ($factor <= 0) {
            return 0;
        }

        return (int) floor($this->availableQuantity($product, minShelfLifeDays: $minShelfLifeDays) / $factor);
    }
}
