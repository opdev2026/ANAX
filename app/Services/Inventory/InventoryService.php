<?php

namespace App\Services\Inventory;

use App\Data\MovementData;
use App\Enums\LotStage;
use App\Enums\MovementType;
use App\Enums\ProductStatus;
use App\Enums\StockStatus;
use App\Events\StockMoved;
use App\Exceptions\InsufficientStockException;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Zone;
use App\Services\Expiry\LotStagingService;
use App\Services\Numbering\DocumentNumberService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The only writer of stock_balances and stock_movements. Every change runs in one transaction and locks rows in a
 * fixed order: product, then lot, then balances. Locking the lot serialises creation of balance rows, which the
 * unique index cannot do when pallet_id or variant is NULL.
 *
 * Quantities are base units. A balance may never go below zero, nor below its reserved quantity.
 */
class InventoryService
{
    public function __construct(
        private CostingService $costing,
        private DocumentNumberService $documentNumbers,
    ) {}

    /**
     * Applies one ledger row: validates it, updates the balances, writes the movement and fires StockMoved.
     *
     * @throws InventoryException
     * @throws InsufficientStockException
     */
    public function move(MovementData $data): StockMovement
    {
        return DB::transaction(fn (): StockMovement => $this->apply($data));
    }

    /**
     * Receives stock into a location: finds or creates the lot (vendor lot when the product is lot tracked, an
     * internal lot otherwise), records a Receipt and locks the costing method.
     *
     * @param  array<string, mixed>  $attributes  lot_number, expires_on, manufactured_on, vendor_id, product_variant_id,
     *                                            stage, status, pallet, unit, unit_qty, source, reason, notes, occurred_at
     *
     * @throws InventoryException
     */
    public function receive(User $user, Product $product, Location $location, float $qty, int $unitCostCents, array $attributes = []): StockMovement
    {
        return $this->receiveAs(MovementType::Receipt, $user, $product, $location, $qty, $unitCostCents, $attributes);
    }

    /**
     * Opening balance of a product (Phase 18 go-live count): same as a receipt, recorded as an OpeningBalance movement.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InventoryException
     */
    public function openingBalance(User $user, Product $product, Location $location, float $qty, int $unitCostCents, array $attributes = []): StockMovement
    {
        return $this->receiveAs(MovementType::OpeningBalance, $user, $product, $location, $qty, $unitCostCents, $attributes);
    }

    /**
     * Adds stock that is not a purchase into a new or existing lot: count gains, kit builds, opening balances.
     *
     * @param  array<string, mixed>  $attributes  lot_number, expires_on, manufactured_on, vendor_id, product_variant_id,
     *                                            stage, status, pallet, source, reason, notes, occurred_at
     *
     * @throws InventoryException
     */
    public function receiveAs(MovementType $type, User $user, Product $product, Location $location, float $qty, int $unitCostCents, array $attributes = []): StockMovement
    {
        return DB::transaction(function () use ($type, $user, $product, $location, $qty, $unitCostCents, $attributes): StockMovement {
            $lockedProduct = $this->lockProduct($product);
            $lot = $this->resolveReceiptLot($lockedProduct, $attributes, $unitCostCents);

            $this->costing->markCostingLocked();

            $movement = $this->apply(new MovementData(
                type: $type,
                product: $lockedProduct,
                lot: $lot,
                qty: $qty,
                user: $user,
                toLocation: $location,
                toStatus: $attributes['status'] ?? null,
                toPallet: $attributes['pallet'] ?? null,
                unitCostCents: $unitCostCents,
                source: $attributes['source'] ?? null,
                reason: $attributes['reason'] ?? null,
                notes: $attributes['notes'] ?? null,
                occurredAt: $attributes['occurred_at'] ?? null,
            ));

            return $movement;
        });
    }

    /**
     * Takes stock out of one location (shipment by default; pass a type such as Pick or CountAdjustment).
     *
     * @param  array<string, mixed>  $attributes  status, pallet, unit, unit_qty, source, reason, notes, occurred_at
     *
     * @throws InventoryException
     * @throws InsufficientStockException
     */
    public function issue(User $user, Lot $lot, Location $location, float $qty, array $attributes = [], MovementType $type = MovementType::Shipment): StockMovement
    {
        return $this->move($this->dataFor($user, $type, $lot, $qty, $attributes, fromLocation: $location));
    }

    /**
     * Moves stock between two locations, keeping its status unless one is given.
     *
     * @param  array<string, mixed>  $attributes  status, to_status, pallet, to_pallet, unit, unit_qty, source, reason, notes
     *
     * @throws InventoryException
     * @throws InsufficientStockException
     */
    public function transfer(User $user, Lot $lot, Location $from, Location $to, float $qty, array $attributes = []): StockMovement
    {
        $status = $attributes['status'] ?? StockStatus::Available;

        return $this->move($this->dataFor(
            $user,
            MovementType::Transfer,
            $lot,
            $qty,
            [
                ...$attributes,
                'status' => $status,
                'to_status' => $attributes['to_status'] ?? $status,
                'to_pallet' => $attributes['to_pallet'] ?? null,
            ],
            fromLocation: $from,
            toLocation: $to,
        ));
    }

    /**
     * Changes the status of stock sitting in one location (quarantine, damage, return inspection, hold).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InventoryException
     * @throws InsufficientStockException
     */
    public function changeStatus(User $user, Lot $lot, Location $location, StockStatus $from, StockStatus $to, float $qty, string $reason, array $attributes = []): StockMovement
    {
        if (trim($reason) === '') {
            throw InventoryException::reasonRequired();
        }

        return $this->move($this->dataFor(
            $user,
            MovementType::StatusChange,
            $lot,
            $qty,
            [...$attributes, 'status' => $from, 'to_status' => $to, 'notes' => trim($reason)],
            fromLocation: $location,
            toLocation: $location,
        ));
    }

    /**
     * Puts every available balance of a lot on hold (status change to OnHold, same location). Reservations on the
     * lot are released first, since held stock cannot be promised.
     *
     * @return int Number of balances put on hold.
     *
     * @throws InventoryException
     */
    public function placeLotOnHold(User $user, Lot $lot, string $reason): int
    {
        Gate::forUser($user)->authorize('hold_lot');

        if (trim($reason) === '') {
            throw InventoryException::reasonRequired();
        }

        return DB::transaction(function () use ($user, $lot, $reason): int {
            $product = $this->lockProduct(Product::query()->findOrFail($lot->product_id));
            $lockedLot = $this->lockLot($lot);

            if ($lockedLot->is_on_hold) {
                return 0;
            }

            app(ReservationService::class)->releaseForLot($lockedLot);

            $balances = StockBalance::query()
                ->where('lot_id', $lockedLot->getKey())
                ->where('status', StockStatus::Available->value)
                ->where('qty_on_hand', '>', 0)
                ->get();

            if ($balances->isEmpty()) {
                throw InventoryException::lotHasNoStockToHold($lockedLot->lot_number);
            }

            $lockedLot->forceFill(['is_on_hold' => true, 'hold_reason' => trim($reason)])->save();

            $this->eachBalanceMoved($balances, function (StockBalance $balance) use ($user, $product, $lockedLot, $reason): void {
                $this->move($this->dataFor(
                    $user,
                    MovementType::StatusChange,
                    $lockedLot,
                    (float) $balance->qty_on_hand,
                    [
                        'status' => StockStatus::Available,
                        'to_status' => StockStatus::OnHold,
                        'pallet' => $balance->pallet_id,
                        'to_pallet' => $balance->pallet_id,
                        'notes' => 'Lot on hold: '.trim($reason),
                    ],
                    fromLocation: Location::query()->findOrFail($balance->location_id),
                    toLocation: Location::query()->findOrFail($balance->location_id),
                    product: $product,
                ));
            });

            return $balances->count();
        });
    }

    /**
     * Releases a hold: clears the flag and moves the held balances back to Available in place.
     *
     * @return int Number of balances released.
     *
     * @throws InventoryException
     */
    public function releaseLotHold(User $user, Lot $lot): int
    {
        Gate::forUser($user)->authorize('hold_lot');

        return DB::transaction(function () use ($user, $lot): int {
            $product = $this->lockProduct(Product::query()->findOrFail($lot->product_id));
            $lockedLot = $this->lockLot($lot);

            if (! $lockedLot->is_on_hold) {
                throw InventoryException::lotNotOnHold();
            }

            $lockedLot->forceFill(['is_on_hold' => false, 'hold_reason' => null])->save();

            $balances = StockBalance::query()
                ->where('lot_id', $lockedLot->getKey())
                ->where('status', StockStatus::OnHold->value)
                ->where('qty_on_hand', '>', 0)
                ->get();

            $this->eachBalanceMoved($balances, function (StockBalance $balance) use ($user, $product, $lockedLot): void {
                $this->move($this->dataFor(
                    $user,
                    MovementType::StatusChange,
                    $lockedLot,
                    (float) $balance->qty_on_hand,
                    [
                        'status' => StockStatus::OnHold,
                        'to_status' => StockStatus::Available,
                        'pallet' => $balance->pallet_id,
                        'to_pallet' => $balance->pallet_id,
                        'notes' => 'Lot hold released',
                    ],
                    fromLocation: Location::query()->findOrFail($balance->location_id),
                    toLocation: Location::query()->findOrFail($balance->location_id),
                    product: $product,
                ));
            });

            return $balances->count();
        });
    }

    /**
     * Corrects the expiry date of a lot. The old and new dates and the reason go to the activity log through the lot.
     *
     * @throws InventoryException
     */
    public function correctLotExpiry(User $user, Lot $lot, ?CarbonInterface $expiresOn, string $reason): Lot
    {
        Gate::forUser($user)->authorize('correct_lot_expiry');

        if (trim($reason) === '') {
            throw InventoryException::reasonRequired();
        }

        return DB::transaction(function () use ($user, $lot, $expiresOn, $reason): Lot {
            $this->lockProduct(Product::query()->findOrFail($lot->product_id));
            $lockedLot = $this->lockLot($lot);

            $note = sprintf(
                'Expiry corrected to %s: %s',
                $expiresOn?->toDateString() ?? 'none',
                trim($reason),
            );

            $lockedLot->forceFill([
                'expires_on' => $expiresOn?->toDateString(),
                'condition_notes' => trim(($lockedLot->condition_notes ?? '')."\n".$note),
            ])->save();

            // The stage follows the corrected date at once, and is logged. Resolved lazily: the staging service depends on this one.
            app(LotStagingService::class)->restageAfterCorrection($user, $lockedLot);

            return $lockedLot->refresh();
        });
    }

    /**
     * Signed quantity change on one lot at one location: a positive delta adds stock (valued at the lot's cost unless
     * attributes give unit_cost_cents), a negative delta issues it. Used by counts, adjustments, unit breaks and kits.
     *
     * @param  array<string, mixed>  $attributes  pallet, unit_cost_cents, reason, source, notes, occurred_at
     *
     * @throws InventoryException
     * @throws InsufficientStockException
     */
    public function adjust(User $user, Lot $lot, Location $location, float $delta, MovementType $type, array $attributes = []): StockMovement
    {
        if ($delta === 0.0) {
            throw InventoryException::noChange();
        }

        $pallet = $this->palletFromAttribute($attributes['pallet'] ?? null);
        $product = Product::query()->findOrFail($lot->product_id);

        if ($delta > 0) {
            return $this->move(new MovementData(
                type: $type,
                product: $product,
                lot: $lot,
                qty: $delta,
                user: $user,
                toLocation: $location,
                toStatus: StockStatus::Available,
                toPallet: $pallet,
                unitCostCents: (int) ($attributes['unit_cost_cents'] ?? $lot->unit_cost_cents),
                reason: $attributes['reason'] ?? null,
                source: $attributes['source'] ?? null,
                notes: $attributes['notes'] ?? null,
                occurredAt: $attributes['occurred_at'] ?? null,
                batchUuid: $attributes['batch_uuid'] ?? null,
            ));
        }

        return $this->move(new MovementData(
            type: $type,
            product: $product,
            lot: $lot,
            qty: abs($delta),
            user: $user,
            fromLocation: $location,
            fromStatus: StockStatus::Available,
            fromPallet: $pallet,
            reason: $attributes['reason'] ?? null,
            source: $attributes['source'] ?? null,
            notes: $attributes['notes'] ?? null,
            occurredAt: $attributes['occurred_at'] ?? null,
            batchUuid: $attributes['batch_uuid'] ?? null,
        ));
    }

    /**
     * Reverses a movement with a mirrored one: the from and to sides swap, the same quantity, statuses, pallets
     * and cost. Each movement can be reversed once, and a reversal cannot be reversed.
     *
     * @throws InventoryException
     * @throws InsufficientStockException
     */
    public function reverse(User $user, StockMovement $movement, string $reason): StockMovement
    {
        Gate::forUser($user)->authorize('reverse_stock_movement');

        if (trim($reason) === '') {
            throw InventoryException::reasonRequired();
        }

        return DB::transaction(function () use ($user, $movement, $reason): StockMovement {
            $product = $this->lockProduct(Product::query()->findOrFail($movement->product_id));
            $lot = $this->lockLot(Lot::query()->findOrFail($movement->lot_id));

            $alreadyReversed = $movement->type === MovementType::Reversal
                || $movement->reverses_movement_id !== null
                || StockMovement::query()->where('reverses_movement_id', $movement->getKey())->exists();

            if ($alreadyReversed) {
                throw InventoryException::alreadyReversed();
            }

            return $this->apply(new MovementData(
                type: MovementType::Reversal,
                product: $product,
                lot: $lot,
                qty: (float) $movement->qty,
                user: $user,
                fromLocation: $this->locationOrNull($movement->to_location_id),
                toLocation: $this->locationOrNull($movement->from_location_id),
                fromStatus: $movement->to_status,
                toStatus: $movement->from_status,
                fromPallet: $this->palletOrNull($movement->to_pallet_id),
                toPallet: $this->palletOrNull($movement->from_pallet_id),
                unitCostCents: $movement->unit_cost_cents,
                reverses: $movement,
                notes: trim($reason),
            ));
        });
    }

    /**
     * Locks the product row and refuses discontinued products. Every stock path starts here.
     *
     * @throws InventoryException
     */
    public function lockProduct(Product $product): Product
    {
        $locked = Product::query()->whereKey($product->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->status === ProductStatus::Discontinued) {
            throw InventoryException::productDiscontinued();
        }

        return $locked;
    }

    public function lockLot(Lot $lot): Lot
    {
        return Lot::query()->whereKey($lot->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * Writes one ledger row. Assumes the caller opened the transaction; move() and the composed operations do.
     *
     * @throws InventoryException
     * @throws InsufficientStockException
     */
    private function apply(MovementData $data): StockMovement
    {
        $product = $this->lockProduct($data->product);
        $lot = $this->lockLot($data->lot);

        if ((int) $lot->product_id !== (int) $product->getKey()) {
            throw InventoryException::lotDoesNotBelongToProduct();
        }

        if ($data->qty <= 0) {
            throw InventoryException::quantityNotPositive();
        }

        $qty = round($data->qty, 4);
        $fromStatus = $data->fromLocation !== null ? ($data->fromStatus ?? StockStatus::Available) : null;
        $toStatus = $data->toLocation !== null ? ($data->toStatus ?? $fromStatus ?? StockStatus::Available) : null;

        if ($fromStatus === null && $toStatus === null) {
            throw InventoryException::noChange();
        }

        $sameLocation = $data->fromLocation !== null
            && $data->toLocation !== null
            && $data->fromLocation->getKey() === $data->toLocation->getKey();

        if ($sameLocation && $fromStatus === $toStatus && $data->fromPallet?->getKey() === $data->toPallet?->getKey()) {
            throw InventoryException::noChange();
        }

        if ($data->toLocation !== null) {
            $this->assertCanReceive($data->toLocation, $toStatus, $lot, $sameLocation);
        }

        // A frozen bin refuses every movement out of it, including a status change in place.
        if ($data->fromLocation !== null && $this->isFrozen($data->fromLocation)) {
            throw InventoryException::locationFrozen($data->fromLocation->code);
        }

        // Source first, so a failing issue never touches the destination.
        $source = null;
        $sourceOnHand = 0.0;
        $remaining = 0.0;

        if ($data->fromLocation !== null) {
            $source = $this->lockBalance($product, $lot, $data->fromLocation, $fromStatus, $data->fromPallet);
            $sourceOnHand = (float) $source?->qty_on_hand;
            $sourceReserved = (float) $source?->qty_reserved;
            $remaining = round($sourceOnHand - $qty, 4);

            if ($source === null || $remaining < 0 || $remaining < $sourceReserved) {
                $available = $fromStatus === StockStatus::Available
                    ? max(0.0, $sourceOnHand - $sourceReserved)
                    : max(0.0, $sourceOnHand);

                throw InsufficientStockException::forBalance($qty, $available);
            }
        }

        $destination = null;

        if ($data->toLocation !== null) {
            $destination = $this->lockBalance($product, $lot, $data->toLocation, $toStatus, $data->toPallet)
                ?? $this->createBalance($product, $lot, $data->toLocation, $toStatus, $data->toPallet);
        }

        $isReceipt = $data->fromLocation === null;
        $reversesReceipt = $data->reverses !== null && $data->reverses->from_location_id === null;

        if ($isReceipt) {
            $unitCostCents = $data->unitCostCents ?? throw InventoryException::unitCostRequired();
            $this->costing->applyReceipt($product, $qty, $unitCostCents);
        } elseif ($reversesReceipt) {
            // Undo the receipt at the cost it came in at, before the balance below loses the quantity.
            $unitCostCents = (int) $data->reverses->unit_cost_cents;
            $this->costing->applyReceiptReversal($product, $qty, $unitCostCents);
        } else {
            $unitCostCents = $this->costing->unitCostForIssue($product, $lot);
        }

        $source?->forceFill(['qty_on_hand' => $remaining])->save();

        if ($destination !== null) {
            $destination->forceFill([
                'qty_on_hand' => round((float) $destination->qty_on_hand + $qty, 4),
            ])->save();
        }

        if ($data->toPallet !== null && $data->toLocation !== null) {
            Pallet::query()->whereKey($data->toPallet->getKey())->update([
                'location_id' => $data->toLocation->getKey(),
                'updated_at' => now(),
            ]);
        }

        $movement = StockMovement::query()->create([
            'uuid' => (string) Str::uuid(),
            'batch_uuid' => $data->batchUuid ?? (string) Str::uuid(),
            'type' => $data->type,
            'product_id' => $product->getKey(),
            'product_variant_id' => $lot->product_variant_id,
            'lot_id' => $lot->getKey(),
            'warehouse_id' => $data->toLocation?->warehouse_id ?? $data->fromLocation?->warehouse_id,
            'from_location_id' => $data->fromLocation?->getKey(),
            'to_location_id' => $data->toLocation?->getKey(),
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'pallet_id' => $data->toPallet?->getKey() ?? $data->fromPallet?->getKey(),
            'from_pallet_id' => $data->fromPallet?->getKey(),
            'to_pallet_id' => $data->toPallet?->getKey(),
            'qty' => $qty,
            'uom_id' => $data->unit?->getKey(),
            'uom_qty' => $data->unitQty,
            'unit_cost_cents' => $unitCostCents,
            'total_cost_cents' => (int) round($qty * $unitCostCents),
            'source_type' => $data->source?->getMorphClass(),
            'source_id' => $data->source?->getKey(),
            'reason_code_id' => $data->reason?->getKey(),
            'reverses_movement_id' => $data->reverses?->getKey(),
            'notes' => $data->notes,
            'user_id' => $data->user->getKey(),
            'occurred_at' => $data->occurredAt ?? now(),
            'created_at' => now(),
        ]);

        event(new StockMoved($movement));

        return $movement;
    }

    /**
     * Destination checks: location active, not frozen (unless the status changes in place), accepts the status,
     * and an Available destination needs a sellable, unheld, unexpired lot.
     *
     * @throws InventoryException
     */
    private function assertCanReceive(Location $location, ?StockStatus $status, Lot $lot, bool $sameLocation): void
    {
        if (! $location->is_active) {
            throw InventoryException::locationInactive($location->code);
        }

        if (! $sameLocation && $this->isFrozen($location)) {
            throw InventoryException::locationFrozen($location->code);
        }

        if ($status === null) {
            return;
        }

        if (! $location->acceptsStatus($status)) {
            throw InventoryException::statusNotAccepted($location->code, $status->getLabel());
        }

        if ($status === StockStatus::Available) {
            if ($lot->is_on_hold) {
                throw InventoryException::lotOnHold($lot->lot_number);
            }

            if (! $lot->stage->isSellable() || ! $this->isNotExpired($lot)) {
                throw InventoryException::lotNotSellable($lot->lot_number);
            }
        }
    }

    private function isFrozen(Location $location): bool
    {
        // Re-read the flags: a count may have frozen the bin after the caller loaded its copy.
        $current = Location::query()->whereKey($location->getKey())->first(['id', 'is_frozen', 'zone_id']);

        if ((bool) ($current?->is_frozen ?? $location->is_frozen)) {
            return true;
        }

        $zoneId = $current?->zone_id ?? $location->zone_id;

        if ($zoneId === null) {
            return false;
        }

        return (bool) Zone::query()->whereKey($zoneId)->value('is_frozen');
    }

    private function isNotExpired(Lot $lot): bool
    {
        return $lot->expires_on === null || $lot->expires_on->gte(now()->startOfDay());
    }

    /**
     * Balance for the exact key, locked. Null when none exists yet.
     */
    private function lockBalance(Product $product, Lot $lot, Location $location, ?StockStatus $status, ?Pallet $pallet): ?StockBalance
    {
        return StockBalance::query()
            ->where('product_id', $product->getKey())
            ->where('lot_id', $lot->getKey())
            ->where('location_id', $location->getKey())
            ->where('status', $status?->value)
            ->when($lot->product_variant_id !== null, fn ($query) => $query->where('product_variant_id', $lot->product_variant_id), fn ($query) => $query->whereNull('product_variant_id'))
            ->when($pallet !== null, fn ($query) => $query->where('pallet_id', $pallet?->getKey()), fn ($query) => $query->whereNull('pallet_id'))
            ->lockForUpdate()
            ->first();
    }

    private function createBalance(Product $product, Lot $lot, Location $location, ?StockStatus $status, ?Pallet $pallet): StockBalance
    {
        return StockBalance::query()->create([
            'product_id' => $product->getKey(),
            'product_variant_id' => $lot->product_variant_id,
            'lot_id' => $lot->getKey(),
            'location_id' => $location->getKey(),
            'warehouse_id' => $location->warehouse_id,
            'pallet_id' => $pallet?->getKey(),
            'status' => $status?->value,
            'qty_on_hand' => 0,
            'qty_reserved' => 0,
        ]);
    }

    /**
     * Lot for a receipt: an existing lot with the same vendor lot number is reused, otherwise one is created.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws InventoryException
     */
    private function resolveReceiptLot(Product $product, array $attributes, int $unitCostCents): Lot
    {
        $lotNumber = trim((string) ($attributes['lot_number'] ?? ''));

        if ($product->is_lot_tracked && $lotNumber === '') {
            throw InventoryException::lotNumberRequired();
        }

        if ($product->is_expiry_tracked && empty($attributes['expires_on'])) {
            throw InventoryException::expiryRequired();
        }

        $isInternal = $lotNumber === '';
        $lotNumber = $isInternal ? (string) $this->documentNumbers->nextWithoutYear('lot') : $lotNumber;
        $variantId = $attributes['product_variant_id'] ?? null;

        $existing = Lot::query()
            ->where('product_id', $product->getKey())
            ->where('lot_number', $lotNumber)
            ->when($variantId !== null, fn ($query) => $query->where('product_variant_id', $variantId), fn ($query) => $query->whereNull('product_variant_id'))
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return Lot::query()->create([
            'product_id' => $product->getKey(),
            'product_variant_id' => $variantId,
            'lot_number' => $lotNumber,
            'is_internal' => $isInternal,
            'expires_on' => $attributes['expires_on'] ?? null,
            'manufactured_on' => $attributes['manufactured_on'] ?? null,
            'stage' => $attributes['stage'] ?? LotStage::Available,
            'stage_changed_at' => now(),
            'received_at' => $attributes['occurred_at'] ?? now(),
            'vendor_id' => $attributes['vendor_id'] ?? null,
            'unit_cost_cents' => $unitCostCents,
            'is_sold_as_is' => (bool) ($attributes['is_sold_as_is'] ?? false),
            'condition_notes' => $attributes['condition_notes'] ?? null,
            'is_on_hold' => false,
        ]);
    }

    /**
     * Builds the DTO for an operation that names its locations and statuses in the attributes array.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function dataFor(
        User $user,
        MovementType $type,
        Lot $lot,
        float $qty,
        array $attributes,
        ?Location $fromLocation = null,
        ?Location $toLocation = null,
        ?Product $product = null,
    ): MovementData {
        return new MovementData(
            type: $type,
            product: $product ?? Product::query()->findOrFail($lot->product_id),
            lot: $lot,
            qty: $qty,
            user: $user,
            fromLocation: $fromLocation,
            toLocation: $toLocation,
            fromStatus: $attributes['status'] ?? null,
            toStatus: $attributes['to_status'] ?? null,
            fromPallet: $this->palletFromAttribute($attributes['pallet'] ?? null),
            toPallet: $this->palletFromAttribute($attributes['to_pallet'] ?? null),
            unit: $attributes['unit'] ?? null,
            unitQty: $attributes['unit_qty'] ?? null,
            source: $attributes['source'] ?? null,
            reason: $attributes['reason'] ?? null,
            notes: $attributes['notes'] ?? null,
            occurredAt: $attributes['occurred_at'] ?? null,
        );
    }

    /**
     * @param  callable(StockBalance): void  $move
     * @param  iterable<StockBalance>  $balances
     */
    private function eachBalanceMoved(iterable $balances, callable $move): void
    {
        foreach ($balances as $balance) {
            $move($balance);
        }
    }

    private function locationOrNull(?int $locationId): ?Location
    {
        return $locationId === null ? null : Location::query()->findOrFail($locationId);
    }

    private function palletOrNull(?int $palletId): ?Pallet
    {
        return $palletId === null ? null : Pallet::query()->findOrFail($palletId);
    }

    private function palletFromAttribute(mixed $pallet): ?Pallet
    {
        if ($pallet === null || $pallet instanceof Pallet) {
            return $pallet;
        }

        return Pallet::query()->findOrFail((int) $pallet);
    }
}
