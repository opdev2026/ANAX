<?php

namespace App\Services\InventoryControl;

use App\Data\MovementData;
use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Enums\UnitConversionType;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\UnitConversion;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PalletService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Breaking a pallet or carton into smaller units, and repacking loose pieces into cartons. Stock is always held in base
 * units, so the quantity and its cost do not change: only the pallet linkage moves, and every change is logged as a
 * UnitConversion with its UnitBreak or Repack movement.
 */
class UnitConversionService
{
    public function __construct(
        private InventoryService $inventory,
        private PalletService $pallets,
    ) {}

    /**
     * Breaks $fromUomQty of $fromUnit (a carton) into $toUnit (pieces) at a bin. The broken quantity leaves its pallet and
     * lands loose in the same bin; the rest of the pallet stays where it was. Phase 11 calls this during picking, with the
     * pick line as $source.
     *
     * @throws InventoryControlException
     */
    public function breakUnit(User $user, Lot $lot, Location $location, ProductUnit $fromUnit, float $fromUomQty, ProductUnit $toUnit, ?Pallet $pallet = null, ?Model $source = null): UnitConversion
    {
        Gate::forUser($user)->authorize('break_unit');

        if ((float) $fromUnit->factor <= (float) $toUnit->factor) {
            throw InventoryControlException::breakNotLarger();
        }

        if ($fromUomQty <= 0) {
            throw InventoryControlException::quantityNotPositive();
        }

        $product = Product::query()->findOrFail($lot->product_id);
        $baseQty = $product->convertToBase($fromUnit, $fromUomQty);

        return DB::transaction(function () use ($user, $lot, $location, $fromUnit, $fromUomQty, $toUnit, $pallet, $source, $product, $baseQty): UnitConversion {
            $conversion = $this->log(UnitConversionType::Break, $user, $product, $lot, $location, $fromUnit, $fromUomQty, $toUnit, round($baseQty / (float) $toUnit->factor, 4), $pallet, $source);

            if ($pallet !== null) {
                $this->inventory->move(new MovementData(
                    type: MovementType::UnitBreak,
                    product: $product,
                    lot: $lot,
                    qty: $baseQty,
                    user: $user,
                    fromLocation: $location,
                    toLocation: $location,
                    fromStatus: StockStatus::Available,
                    toStatus: StockStatus::Available,
                    fromPallet: $pallet,
                    toPallet: null,
                    unit: $fromUnit,
                    unitQty: $fromUomQty,
                    source: $conversion,
                    notes: 'Unit break '.$conversion->number,
                ));
            }

            return $conversion->refresh();
        });
    }

    /**
     * Packs loose pieces into a new carton on a new pallet at the bin. $toUomQty cartons of $toUnit are made from
     * $toUomQty x factor pieces, taken from the loose stock (or from $fromPallet when given).
     *
     * @throws InventoryControlException
     */
    public function repack(User $user, Lot $lot, Location $location, ProductUnit $toUnit, float $toUomQty, ?Pallet $fromPallet = null): UnitConversion
    {
        Gate::forUser($user)->authorize('repack_unit');

        if ($toUomQty <= 0) {
            throw InventoryControlException::quantityNotPositive();
        }

        $product = Product::query()->findOrFail($lot->product_id);
        $pieces = $product->convertToBase($toUnit, $toUomQty);
        $pieceUnit = $product->baseUnit()->first();

        return DB::transaction(function () use ($user, $lot, $location, $toUnit, $toUomQty, $fromPallet, $product, $pieces, $pieceUnit): UnitConversion {
            $warehouse = Warehouse::query()->findOrFail($location->warehouse_id);
            $newPallet = $this->pallets->create($warehouse, $location);

            $conversion = $this->log(UnitConversionType::Repack, $user, $product, $lot, $location, $pieceUnit, $pieces, $toUnit, $toUomQty, $newPallet, null);

            $this->inventory->move(new MovementData(
                type: MovementType::Repack,
                product: $product,
                lot: $lot,
                qty: $pieces,
                user: $user,
                fromLocation: $location,
                toLocation: $location,
                fromStatus: StockStatus::Available,
                toStatus: StockStatus::Available,
                fromPallet: $fromPallet,
                toPallet: $newPallet,
                unit: $toUnit,
                unitQty: $toUomQty,
                source: $conversion,
                notes: 'Repack '.$conversion->number,
            ));

            return $conversion->refresh();
        });
    }

    /**
     * @throws InventoryControlException
     */
    private function log(UnitConversionType $type, User $user, Product $product, Lot $lot, Location $location, ?ProductUnit $fromUnit, float $fromQty, ProductUnit $toUnit, float $toQty, ?Pallet $pallet, ?Model $source): UnitConversion
    {
        return UnitConversion::query()->create([
            'type' => $type,
            'product_id' => $product->getKey(),
            'lot_id' => $lot->getKey(),
            'location_id' => $location->getKey(),
            'from_unit_id' => $fromUnit?->getKey(),
            'from_uom_qty' => $fromQty,
            'to_unit_id' => $toUnit->getKey(),
            'to_uom_qty' => $toQty,
            'pallet_id' => $pallet?->getKey(),
            'source_type' => $source?->getMorphClass(),
            'source_id' => $source?->getKey(),
            'user_id' => $user->getKey(),
        ]);
    }
}
