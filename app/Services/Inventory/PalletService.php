<?php

namespace App\Services\Inventory;

use App\Data\MovementData;
use App\Enums\MovementType;
use App\Enums\PalletStatus;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * Pallets (license plates). Moving or dissolving a pallet is one batch: every balance on it gets its own ledger row,
 * all sharing one batch_uuid, so the whole move reads as one document action.
 */
class PalletService
{
    public function __construct(private InventoryService $inventory) {}

    public function create(Warehouse $warehouse, ?Location $location = null): Pallet
    {
        return Pallet::query()->create([
            'warehouse_id' => $warehouse->getKey(),
            'location_id' => $location?->getKey(),
            'status' => PalletStatus::Open,
            'is_mixed' => false,
        ]);
    }

    /**
     * Moves every balance on the pallet to the destination. Returns the batch uuid of the movement rows.
     *
     * @throws AuthorizationException
     * @throws InventoryException
     */
    public function moveWhole(User $user, Pallet $pallet, Location $destination): string
    {
        Gate::forUser($user)->authorize('move_pallet');

        return DB::transaction(function () use ($user, $pallet, $destination): string {
            $lockedPallet = Pallet::query()->whereKey($pallet->getKey())->lockForUpdate()->firstOrFail();

            $this->assertMovable($lockedPallet);

            $batchUuid = (string) Str::uuid();

            foreach ($this->balancesOn($lockedPallet) as $balance) {
                $this->inventory->move(new MovementData(
                    type: MovementType::Transfer,
                    product: Product::query()->findOrFail($balance->product_id),
                    lot: Lot::query()->findOrFail($balance->lot_id),
                    qty: (float) $balance->qty_on_hand,
                    user: $user,
                    fromLocation: Location::query()->findOrFail($balance->location_id),
                    toLocation: $destination,
                    fromStatus: $balance->status,
                    toStatus: $balance->status,
                    fromPallet: $lockedPallet,
                    toPallet: $lockedPallet,
                    notes: 'Pallet '.$lockedPallet->code.' moved',
                    batchUuid: $batchUuid,
                ));
            }

            $lockedPallet->forceFill(['location_id' => $destination->getKey()])->save();

            return $batchUuid;
        });
    }

    /**
     * Takes the stock off the pallet: each balance becomes loose stock in the same location, then the pallet is
     * marked dissolved and unplaced. Returns the number of balances moved.
     *
     * @throws AuthorizationException
     * @throws InventoryException
     */
    public function dissolve(User $user, Pallet $pallet): int
    {
        Gate::forUser($user)->authorize('dissolve_pallet');

        return DB::transaction(function () use ($user, $pallet): int {
            $lockedPallet = Pallet::query()->whereKey($pallet->getKey())->lockForUpdate()->firstOrFail();

            $this->assertMovable($lockedPallet);

            $batchUuid = (string) Str::uuid();
            $balances = $this->balancesOn($lockedPallet);

            foreach ($balances as $balance) {
                $this->inventory->move(new MovementData(
                    type: MovementType::Transfer,
                    product: Product::query()->findOrFail($balance->product_id),
                    lot: Lot::query()->findOrFail($balance->lot_id),
                    qty: (float) $balance->qty_on_hand,
                    user: $user,
                    fromLocation: Location::query()->findOrFail($balance->location_id),
                    toLocation: Location::query()->findOrFail($balance->location_id),
                    fromStatus: $balance->status,
                    toStatus: $balance->status,
                    fromPallet: $lockedPallet,
                    toPallet: null,
                    notes: 'Pallet '.$lockedPallet->code.' dissolved',
                    batchUuid: $batchUuid,
                ));
            }

            $lockedPallet->forceFill([
                'status' => PalletStatus::Dissolved,
                'location_id' => null,
            ])->save();

            return $balances->count();
        });
    }

    /**
     * @throws InventoryException
     */
    private function assertMovable(Pallet $pallet): void
    {
        if (in_array($pallet->status, [PalletStatus::Dissolved, PalletStatus::Shipped], true)) {
            throw InventoryException::palletNotMovable($pallet->code);
        }
    }

    /**
     * Balances with stock on the pallet, ordered by id so moves always lock in the same order.
     *
     * @return Collection<int, StockBalance>
     */
    private function balancesOn(Pallet $pallet): Collection
    {
        return StockBalance::query()
            ->where('pallet_id', $pallet->getKey())
            ->where('qty_on_hand', '>', 0)
            ->orderBy('id')
            ->get();
    }
}
