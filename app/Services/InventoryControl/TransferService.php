<?php

namespace App\Services\InventoryControl;

use App\Enums\LocationType;
use App\Enums\TransferState;
use App\Enums\TransferType;
use App\Events\TransferVarianceRecorded;
use App\Models\Location;
use App\Models\ReasonCode;
use App\Models\StockAdjustment;
use App\Models\Transfer;
use App\Models\TransferLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Bin-to-bin moves (immediate) and warehouse-to-warehouse moves, which go through the destination's in-transit location
 * until the receiving side scans them in. A shortfall stays in transit until the Manager writes it off.
 */
class TransferService
{
    public function __construct(
        private InventoryService $inventory,
        private AdjustmentService $adjustments,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  type, from_warehouse_id, to_warehouse_id, notes
     *
     * @throws InventoryControlException
     */
    public function create(User $user, array $attributes): Transfer
    {
        Gate::forUser($user)->authorize('create_transfer');

        $type = $attributes['type'] instanceof TransferType ? $attributes['type'] : TransferType::from((string) $attributes['type']);
        $from = (int) $attributes['from_warehouse_id'];
        $to = $type === TransferType::BinToBin ? $from : (int) ($attributes['to_warehouse_id'] ?? 0);

        if ($type === TransferType::WarehouseToWarehouse && $to === $from) {
            throw InventoryControlException::invalidState('transfer', 'between one warehouse');
        }

        return Transfer::query()->create([
            'type' => $type,
            'state' => TransferState::Draft,
            'from_warehouse_id' => $from,
            'to_warehouse_id' => $to,
            'notes' => $attributes['notes'] ?? null,
            'created_by' => $user->getKey(),
        ]);
    }

    /**
     * Opens a transfer with its lines in one transaction.
     *
     * @param  array<string, mixed>  $attributes  type, from_warehouse_id, to_warehouse_id, notes
     * @param  list<array<string, mixed>>  $lines  product_id, lot_id, pallet_id, from_location_id, to_location_id, qty_sent
     *
     * @throws InventoryControlException
     */
    public function createWithLines(User $user, array $attributes, array $lines): Transfer
    {
        return DB::transaction(function () use ($user, $attributes, $lines): Transfer {
            $transfer = $this->create($user, $attributes);

            foreach ($lines as $line) {
                $transfer->lines()->create([
                    'product_id' => $line['product_id'],
                    'lot_id' => $line['lot_id'],
                    'pallet_id' => $line['pallet_id'] ?? null,
                    'from_location_id' => $line['from_location_id'],
                    'to_location_id' => $line['to_location_id'] ?? null,
                    'qty_sent' => $line['qty_sent'],
                ]);
            }

            return $transfer->refresh();
        });
    }

    /**
     * Takes the goods out: bin-to-bin lands in the destination bin, warehouse-to-warehouse lands in transit.
     *
     * @throws InventoryControlException
     */
    public function ship(User $user, Transfer $transfer): Transfer
    {
        Gate::forUser($user)->authorize('ship_transfer');

        return DB::transaction(function () use ($user, $transfer): Transfer {
            $locked = Transfer::query()->whereKey($transfer->getKey())->lockForUpdate()->firstOrFail();

            $next = $locked->type === TransferType::WarehouseToWarehouse ? TransferState::InTransit : TransferState::Completed;

            if (! $locked->state->canTransitionTo($next)) {
                throw InventoryControlException::invalidState('transfer', $locked->state->getLabel());
            }

            $locked->load(['lines.lot', 'lines.product', 'lines.pallet', 'lines.fromLocation', 'lines.toLocation', 'fromWarehouse', 'toWarehouse']);

            if ($locked->lines->isEmpty()) {
                throw InventoryControlException::noLines('transfer');
            }

            $transit = $locked->type === TransferType::WarehouseToWarehouse
                ? $this->transitFor($locked->toWarehouse)
                : null;

            foreach ($locked->lines as $line) {
                $this->assertInWarehouse($line->fromLocation, $locked->fromWarehouse);

                if ((float) $line->qty_sent <= 0) {
                    throw InventoryControlException::quantityNotPositive();
                }

                $attributes = ['pallet' => $line->pallet, 'source' => $locked, 'notes' => 'Transfer '.$locked->number];

                if ($transit !== null) {
                    $this->inventory->transfer($user, $line->lot, $line->fromLocation, $transit, (float) $line->qty_sent, $attributes);

                    continue;
                }

                if ($line->toLocation === null) {
                    throw InventoryControlException::locationNotInWarehouse('(none)', $locked->fromWarehouse->name);
                }

                $this->assertInWarehouse($line->toLocation, $locked->toWarehouse);

                $this->inventory->transfer($user, $line->lot, $line->fromLocation, $line->toLocation, (float) $line->qty_sent, $attributes);
            }

            $locked->forceFill([
                'state' => $next,
                'shipped_at' => now(),
                'shipped_by' => $user->getKey(),
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Receiving side scans what arrived. $receipts is keyed by transfer line id: ['qty' => float, 'to_location_id' => int].
     * Goods received go to the bin; the shortfall stays in transit and is flagged to the Manager.
     *
     * @param  array<int, array{qty: float|string, to_location_id?: int|null}>  $receipts
     *
     * @throws InventoryControlException
     */
    public function receive(User $user, Transfer $transfer, array $receipts): Transfer
    {
        Gate::forUser($user)->authorize('receive_transfer');

        $variances = DB::transaction(function () use ($user, $transfer, $receipts): array {
            $locked = Transfer::query()->whereKey($transfer->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== TransferState::InTransit) {
                throw InventoryControlException::invalidState('transfer', $locked->state->getLabel());
            }

            $locked->load(['lines.lot', 'lines.product', 'toWarehouse']);
            $transit = $this->transitFor($locked->toWarehouse);
            $variances = [];

            foreach ($locked->lines as $line) {
                $entry = $receipts[$line->getKey()] ?? ['qty' => 0];
                $received = round((float) ($entry['qty'] ?? 0), 4);
                $sent = (float) $line->qty_sent;

                if ($received < 0 || $received > $sent) {
                    throw InventoryControlException::transferLineOutOfRange($sent, $received);
                }

                if ($received > 0) {
                    $toLocation = Location::query()->find($entry['to_location_id'] ?? null);

                    if ($toLocation === null) {
                        throw InventoryControlException::locationNotInWarehouse('(none)', $locked->toWarehouse->name);
                    }

                    $this->assertInWarehouse($toLocation, $locked->toWarehouse);

                    $this->inventory->transfer($user, $line->lot, $transit, $toLocation, $received, [
                        'source' => $locked,
                        'notes' => 'Received on transfer '.$locked->number,
                    ]);
                }

                $variance = round($sent - $received, 4);

                $line->forceFill([
                    'qty_received' => $received,
                    'variance_qty' => $variance,
                ])->save();

                if ($variance > 0) {
                    $variances[] = $line;
                }
            }

            $locked->forceFill([
                'state' => $variances === [] ? TransferState::Completed : TransferState::Received,
                'received_at' => now(),
                'received_by' => $user->getKey(),
            ])->save();

            return $variances;
        });

        foreach ($variances as $line) {
            event(new TransferVarianceRecorded($line));
        }

        return $transfer->refresh();
    }

    /**
     * Manager writes a shortfall off: an adjustment removes the missing quantity from the destination's transit location,
     * and goes through the usual approval. The line is resolved once it is recorded; the transfer completes when none are open.
     *
     * @throws InventoryControlException
     */
    public function writeOffVariance(User $manager, TransferLine $line, ReasonCode $reason, string $note): StockAdjustment
    {
        Gate::forUser($manager)->authorize('approve_stock_adjustment');

        return DB::transaction(function () use ($manager, $line, $reason, $note): StockAdjustment {
            $locked = TransferLine::query()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();
            $transfer = Transfer::query()->findOrFail($locked->transfer_id);

            if ($transfer->state !== TransferState::Received) {
                throw InventoryControlException::invalidState('transfer', $transfer->state->getLabel());
            }

            $variance = (float) $locked->variance_qty;

            if ($variance <= 0 || $locked->variance_reason_code_id !== null) {
                throw InventoryControlException::invalidState('transfer line', 'resolved');
            }

            $locked->load(['lot', 'product']);
            $transit = $this->transitFor(Warehouse::query()->findOrFail($transfer->to_warehouse_id));

            $adjustment = $this->adjustments->create($manager, [
                'warehouse_id' => $transfer->to_warehouse_id,
                'reason_code_id' => $reason->getKey(),
                'notes' => "Shortfall on transfer {$transfer->number}: {$note}",
            ]);

            $adjustment->lines()->create([
                'product_id' => $locked->product_id,
                'lot_id' => $locked->lot_id,
                'location_id' => $transit->getKey(),
                'qty_delta' => -$variance,
                'reason_code_id' => $reason->getKey(),
                'note' => $note,
            ]);

            $this->adjustments->priceLines($adjustment);
            $adjustment = $this->adjustments->submit($manager, $adjustment);

            $locked->forceFill(['variance_reason_code_id' => $reason->getKey()])->save();

            $open = TransferLine::query()
                ->where('transfer_id', $transfer->getKey())
                ->where('variance_qty', '>', 0)
                ->whereNull('variance_reason_code_id')
                ->count();

            if ($open === 0) {
                $transfer->forceFill(['state' => TransferState::Completed])->save();
            }

            return $adjustment;
        });
    }

    /**
     * Cancels a draft, or an in-transit transfer nothing has been received on: the stock goes back to where it came from.
     *
     * @throws InventoryControlException
     */
    public function cancel(User $user, Transfer $transfer): Transfer
    {
        Gate::forUser($user)->authorize('cancel_transfer');

        return DB::transaction(function () use ($user, $transfer): Transfer {
            $locked = Transfer::query()->whereKey($transfer->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->state->canTransitionTo(TransferState::Cancelled)) {
                throw InventoryControlException::invalidState('transfer', $locked->state->getLabel());
            }

            if ($locked->state === TransferState::InTransit) {
                if ($locked->lines()->whereNotNull('qty_received')->exists()) {
                    throw InventoryControlException::invalidState('transfer', 'partly received');
                }

                $locked->load(['lines.lot', 'lines.pallet', 'lines.fromLocation', 'toWarehouse']);
                $transit = $this->transitFor($locked->toWarehouse);

                foreach ($locked->lines as $line) {
                    $this->inventory->transfer($user, $line->lot, $transit, $line->fromLocation, (float) $line->qty_sent, [
                        'source' => $locked,
                        'notes' => 'Transfer '.$locked->number.' cancelled',
                    ]);
                }
            }

            $locked->forceFill(['state' => TransferState::Cancelled])->save();

            return $locked->refresh();
        });
    }

    /**
     * The in-transit location of a warehouse.
     *
     * @throws InventoryControlException
     */
    public function transitFor(Warehouse $warehouse): Location
    {
        $transit = $warehouse->systemLocation(LocationType::InTransit);

        if ($transit === null) {
            throw InventoryControlException::noTransitLocation($warehouse->name);
        }

        return $transit;
    }

    /**
     * @throws InventoryControlException
     */
    private function assertInWarehouse(?Location $location, Warehouse $warehouse): void
    {
        if ($location === null || $location->warehouse_id !== $warehouse->getKey()) {
            throw InventoryControlException::locationNotInWarehouse($location?->code ?? '(none)', $warehouse->name);
        }
    }
}
