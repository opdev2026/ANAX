<?php

namespace App\Services\InventoryControl;

use App\Enums\LocationType;
use App\Enums\ReplenishmentTaskStatus;
use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ReplenishmentTask;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Pick-face refill. When a pick face falls below its minimum, tasks move the oldest-expiry bulk stock up to its maximum,
 * rounded to whole cartons. Each task is a bin-to-bin transfer done by scanning.
 */
class ReplenishmentService
{
    public function __construct(private InventoryService $inventory) {}

    /**
     * Opens refill tasks for every pick face below its minimum that has no open task. Safe to run hourly.
     *
     * @return int Number of tasks created.
     */
    public function generate(): int
    {
        $created = 0;

        Location::query()
            ->where('is_pick_face', true)
            ->where('is_active', true)
            ->where('is_frozen', false)
            ->whereNotNull('fixed_product_id')
            ->whereNotNull('min_qty')
            ->whereNotNull('max_qty')
            ->get()
            ->each(function (Location $pickFace) use (&$created): void {
                if ($this->createTasksFor($pickFace) > 0) {
                    $created++;
                }
            });

        return $created;
    }

    /**
     * Creates the refill tasks for one pick face. Returns how many tasks were created (0 when it is not below minimum,
     * already has an open task, or the bulk stock cannot cover it).
     */
    public function createTasksFor(Location $pickFace): int
    {
        $productId = (int) $pickFace->fixed_product_id;
        $onHand = (float) StockBalance::query()
            ->where('location_id', $pickFace->getKey())
            ->where('product_id', $productId)
            ->where('status', StockStatus::Available->value)
            ->sum('qty_on_hand');

        if ($onHand >= (float) $pickFace->min_qty) {
            return 0;
        }

        $hasOpenTask = ReplenishmentTask::query()
            ->where('to_location_id', $pickFace->getKey())
            ->whereIn('status', [ReplenishmentTaskStatus::Open->value, ReplenishmentTaskStatus::InProgress->value])
            ->exists();

        if ($hasOpenTask) {
            return 0;
        }

        $cartonFactor = max(1.0, (float) ProductUnit::query()->where('product_id', $productId)->max('factor'));
        $need = (float) $pickFace->max_qty - $onHand;
        $need = ceil($need / $cartonFactor) * $cartonFactor;

        $created = 0;

        foreach ($this->oldestBulkBalances($productId, (int) $pickFace->warehouse_id) as $balance) {
            if ($need <= 0) {
                break;
            }

            $take = min($need, max(0.0, (float) $balance->qty_on_hand - (float) $balance->qty_reserved));

            if ($take <= 0) {
                continue;
            }

            ReplenishmentTask::query()->create([
                'product_id' => $productId,
                'lot_id' => $balance->lot_id,
                'from_location_id' => $balance->location_id,
                'to_location_id' => $pickFace->getKey(),
                'qty_base' => round($take, 4),
                'status' => ReplenishmentTaskStatus::Open,
            ]);

            $need = round($need - $take, 4);
            $created++;
        }

        return $created;
    }

    /**
     * The warehouse worker scans the bin the stock comes from and the bin it goes to; the transfer posts when both match.
     *
     * @throws InventoryControlException
     */
    public function complete(User $user, ReplenishmentTask $task, Location $scannedFrom, Location $scannedTo): ReplenishmentTask
    {
        Gate::forUser($user)->authorize('perform_replenishment');

        return DB::transaction(function () use ($user, $task, $scannedFrom, $scannedTo): ReplenishmentTask {
            $locked = ReplenishmentTask::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->isOpen()) {
                throw InventoryControlException::invalidState('replenishment task', $locked->status->getLabel());
            }

            if ($scannedFrom->getKey() !== $locked->from_location_id) {
                throw InventoryControlException::wrongBin(Location::query()->findOrFail($locked->from_location_id)->code);
            }

            if ($scannedTo->getKey() !== $locked->to_location_id) {
                throw InventoryControlException::wrongBin(Location::query()->findOrFail($locked->to_location_id)->code);
            }

            $this->inventory->transfer(
                $user,
                Lot::query()->findOrFail($locked->lot_id),
                $scannedFrom,
                $scannedTo,
                (float) $locked->qty_base,
                ['source' => $locked, 'notes' => 'Replenishment task '.$locked->getKey()],
            );

            $locked->forceFill([
                'status' => ReplenishmentTaskStatus::Done,
                'completed_by' => $user->getKey(),
                'completed_at' => now(),
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * @throws InventoryControlException
     */
    public function assign(User $user, ReplenishmentTask $task, ?User $assignee): ReplenishmentTask
    {
        Gate::forUser($user)->authorize('perform_replenishment');

        if (! $task->status->isOpen()) {
            throw InventoryControlException::invalidState('replenishment task', $task->status->getLabel());
        }

        $task->forceFill(['assigned_to' => $assignee?->getKey()])->save();

        return $task->refresh();
    }

    /**
     * @throws InventoryControlException
     */
    public function cancel(User $user, ReplenishmentTask $task): ReplenishmentTask
    {
        Gate::forUser($user)->authorize('perform_replenishment');

        if (! $task->status->isOpen()) {
            throw InventoryControlException::invalidState('replenishment task', $task->status->getLabel());
        }

        $task->forceFill(['status' => ReplenishmentTaskStatus::Cancelled])->save();

        return $task->refresh();
    }

    /**
     * Available bulk balances of a product in a warehouse, earliest expiry first.
     *
     * @return Collection<int, StockBalance>
     */
    private function oldestBulkBalances(int $productId, int $warehouseId): Collection
    {
        return StockBalance::query()
            ->join('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->where('stock_balances.product_id', $productId)
            ->where('stock_balances.warehouse_id', $warehouseId)
            ->where('stock_balances.status', StockStatus::Available->value)
            ->where('stock_balances.qty_on_hand', '>', 0)
            ->where('locations.type', LocationType::Bulk->value)
            ->where('locations.is_frozen', false)
            ->where('lots.is_on_hold', false)
            ->orderByRaw('lots.expires_on IS NULL')
            ->orderBy('lots.expires_on')
            ->orderBy('lots.received_at')
            ->orderBy('stock_balances.id')
            ->get(['stock_balances.lot_id', 'stock_balances.location_id', 'stock_balances.qty_on_hand', 'stock_balances.qty_reserved']);
    }
}
