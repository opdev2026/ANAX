<?php

namespace App\Services\Inventory;

use App\Data\MovementData;
use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Events\LotReservationsReleased;
use App\Exceptions\InsufficientStockException;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\StockReservation;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Soft allocation of sellable stock to a demand line. Lots are picked FEFO for expiry-tracked products (skipping
 * lots that expire before the customer's minimum shelf life) and FIFO otherwise. Reserved quantity is held on the
 * balance, so available = on hand - reserved.
 */
class ReservationService
{
    public function __construct(
        private AvailabilityService $availability,
        private InventoryService $inventory,
    ) {}

    /**
     * Reserves $qty base units for the reservable, across as many balances as needed.
     *
     * Options: variant (ProductVariant), warehouse (Warehouse), min_shelf_life_days (int), user (User, recorded as created_by).
     *
     * @param  array{variant?: ?ProductVariant, warehouse?: ?Warehouse, min_shelf_life_days?: ?int, user?: ?User}  $options
     * @return Collection<int, StockReservation>
     *
     * @throws InsufficientStockException when sellable stock cannot cover the quantity
     * @throws InventoryException
     */
    public function reserve(Model $reservable, Product $product, float $qty, array $options = []): Collection
    {
        if ($qty <= 0) {
            throw InventoryException::quantityNotPositive();
        }

        return DB::transaction(function () use ($reservable, $product, $qty, $options): Collection {
            $lockedProduct = $this->inventory->lockProduct($product);
            $variant = $options['variant'] ?? null;
            $warehouse = $options['warehouse'] ?? null;
            $minShelfLifeDays = $lockedProduct->is_expiry_tracked ? ($options['min_shelf_life_days'] ?? null) : null;

            $candidates = $this->candidateBalances($lockedProduct, $variant, $warehouse, $minShelfLifeDays)->get();

            $remaining = round($qty, 4);
            $reservations = collect();

            foreach ($candidates as $balance) {
                if ($remaining <= 0) {
                    break;
                }

                $free = round((float) $balance->qty_on_hand - (float) $balance->qty_reserved, 4);

                if ($free <= 0) {
                    continue;
                }

                $take = min($free, $remaining);

                $balance->forceFill(['qty_reserved' => round((float) $balance->qty_reserved + $take, 4)])->save();

                $reservations->push(StockReservation::query()->create([
                    'reservable_type' => $reservable->getMorphClass(),
                    'reservable_id' => $reservable->getKey(),
                    'product_id' => $lockedProduct->getKey(),
                    'product_variant_id' => $balance->product_variant_id,
                    'lot_id' => $balance->lot_id,
                    'location_id' => $balance->location_id,
                    'stock_balance_id' => $balance->getKey(),
                    'qty' => $take,
                    'status' => StockReservation::STATUS_ACTIVE,
                    'created_by' => ($options['user'] ?? null)?->getKey(),
                ]));

                $remaining = round($remaining - $take, 4);
            }

            if ($remaining > 0) {
                throw InsufficientStockException::forBalance($qty, round($qty - $remaining, 4));
            }

            return $reservations;
        });
    }

    /**
     * Frees every active reservation of the reservable.
     *
     * @return int Number of reservations released.
     */
    public function release(Model $reservable): int
    {
        return DB::transaction(function () use ($reservable): int {
            $reservations = $this->activeReservationsFor($reservable);

            $this->lockProductsOf($reservations);

            foreach ($reservations as $reservation) {
                $this->releaseBalanceQuantity($reservation);
                $reservation->forceFill(['status' => StockReservation::STATUS_RELEASED])->save();
            }

            return $reservations->count();
        });
    }

    /**
     * Turns the active reservations into pick movements (Pick) from the reserved balances. Each reservation is
     * consumed as a whole.
     *
     * @return Collection<int, StockMovement>
     *
     * @throws InventoryException
     * @throws InsufficientStockException
     */
    public function consume(Model $reservable, User $user): Collection
    {
        return DB::transaction(function () use ($reservable, $user): Collection {
            $reservations = $this->activeReservationsFor($reservable);

            $this->lockProductsOf($reservations);

            $movements = collect();

            foreach ($reservations as $reservation) {
                $balance = StockBalance::query()->whereKey($reservation->stock_balance_id)->lockForUpdate()->firstOrFail();
                $lot = Lot::query()->findOrFail($reservation->lot_id);
                $location = Location::query()->findOrFail($reservation->location_id);
                $pallet = $balance->pallet_id === null ? null : Pallet::query()->findOrFail($balance->pallet_id);
                $product = Product::query()->findOrFail($reservation->product_id);

                $this->releaseBalanceQuantity($reservation);
                $reservation->forceFill(['status' => StockReservation::STATUS_CONSUMED])->save();

                $movements->push($this->inventory->move(new MovementData(
                    type: MovementType::Pick,
                    product: $product,
                    lot: $lot,
                    qty: (float) $reservation->qty,
                    user: $user,
                    fromLocation: $location,
                    fromStatus: StockStatus::Available,
                    fromPallet: $pallet,
                    source: $reservable,
                )));
            }

            return $movements;
        });
    }

    /**
     * Releases and re-reserves the reservable's quantity, with the same options as reserve().
     *
     * @param  array{variant?: ?ProductVariant, warehouse?: ?Warehouse, min_shelf_life_days?: ?int, user?: ?User}  $options
     * @return Collection<int, StockReservation>
     */
    public function reallocate(Model $reservable, Product $product, float $qty, array $options = []): Collection
    {
        return DB::transaction(function () use ($reservable, $product, $qty, $options): Collection {
            $this->release($reservable);

            return $this->reserve($reservable, $product, $qty, $options);
        });
    }

    /**
     * Releases active reservations on a lot (put on hold, or expired). Caller holds the product and lot locks. Fires
     * LotReservationsReleased with the released demand so the sales phase can re-allocate or backorder it.
     *
     * @param  string  $reason  hold or expired
     */
    public function releaseForLot(Lot $lot, string $reason = 'hold'): int
    {
        $reservations = StockReservation::query()
            ->active()
            ->where('lot_id', $lot->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $released = [];

        foreach ($reservations as $reservation) {
            $released[] = [
                'reservation_id' => (int) $reservation->getKey(),
                'reservable_type' => (string) $reservation->reservable_type,
                'reservable_id' => (int) $reservation->reservable_id,
                'product_id' => (int) $reservation->product_id,
                'qty' => (float) $reservation->qty,
            ];

            $this->releaseBalanceQuantity($reservation);
            $reservation->forceFill(['status' => StockReservation::STATUS_RELEASED])->save();
        }

        if ($released !== []) {
            event(new LotReservationsReleased($lot, $released, $reason));
        }

        return count($released);
    }

    /**
     * Sellable balances for a product, ordered FEFO (expiry-tracked) or FIFO, locked for update.
     *
     * @return Builder<StockBalance>
     */
    private function candidateBalances(Product $product, ?ProductVariant $variant, ?Warehouse $warehouse, ?int $minShelfLifeDays): Builder
    {
        $query = $this->availability->sellableBalances()
            ->where('stock_balances.product_id', $product->getKey())
            ->when($variant !== null, fn (Builder $query) => $query->where('stock_balances.product_variant_id', $variant?->getKey()))
            ->when($warehouse !== null, fn (Builder $query) => $query->where('stock_balances.warehouse_id', $warehouse?->getKey()))
            ->when($minShelfLifeDays !== null && $minShelfLifeDays > 0, fn (Builder $query) => $query->where(
                fn (Builder $longEnough) => $longEnough
                    ->whereNull('lots.expires_on')
                    ->orWhereDate('lots.expires_on', '>=', now()->addDays((int) $minShelfLifeDays)->toDateString()),
            ))
            ->select('stock_balances.*');

        if ($product->is_expiry_tracked) {
            $query
                ->orderByRaw('CASE WHEN lots.expires_on IS NULL THEN 1 ELSE 0 END')
                ->orderBy('lots.expires_on')
                ->orderBy('lots.received_at');
        } else {
            $query->orderBy('lots.received_at');
        }

        return $query
            ->orderBy('lots.id')
            ->orderBy('stock_balances.id')
            ->lockForUpdate();
    }

    /**
     * @return Collection<int, StockReservation>
     */
    private function activeReservationsFor(Model $reservable): Collection
    {
        return StockReservation::query()
            ->active()
            ->where('reservable_type', $reservable->getMorphClass())
            ->where('reservable_id', $reservable->getKey())
            ->orderBy('id')
            ->lockForUpdate()
            ->get();
    }

    /**
     * Locks the products of the reservations in id order, the first step of every stock path.
     *
     * @param  Collection<int, StockReservation>  $reservations
     */
    private function lockProductsOf(Collection $reservations): void
    {
        $reservations
            ->pluck('product_id')
            ->unique()
            ->sort()
            ->each(fn (int $productId) => $this->inventory->lockProduct(Product::query()->findOrFail($productId)));
    }

    /**
     * Lowers the balance's reserved quantity by the reservation's quantity (never below zero).
     */
    private function releaseBalanceQuantity(StockReservation $reservation): void
    {
        $balance = StockBalance::query()->whereKey($reservation->stock_balance_id)->lockForUpdate()->firstOrFail();

        $balance->forceFill([
            'qty_reserved' => max(0.0, round((float) $balance->qty_reserved - (float) $reservation->qty, 4)),
        ])->save();
    }
}
