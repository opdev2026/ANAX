<?php

namespace App\Services\Warehouse;

use App\Data\MovementData;
use App\Enums\LocationType;
use App\Enums\MovementType;
use App\Enums\PutawayTaskStatus;
use App\Enums\StockStatus;
use App\Events\PutawayCompleted;
use App\Models\Location;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\PutawayTask;
use App\Models\Receipt;
use App\Models\ReceiptLineLot;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use App\Services\Receiving\ReceivingException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Put-away: tasks that move received stock from its receiving location into a storage bin. A task is completed by
 * scanning the bin, which may differ from the suggestion as long as the bin can take the stock.
 */
class PutawayService
{
    public function __construct(
        private InventoryService $inventory,
        private PutawaySuggester $suggester,
    ) {}

    /**
     * Creates a task for every receipt lot lot that sits in the receiving location and has none open. Lots held in
     * quarantine or damage get no task until they are released. Safe to run again.
     *
     * @return int Tasks created.
     */
    public function createTasksForReceipt(Receipt $receipt): int
    {
        $receipt->loadMissing('warehouse');

        $receiving = $receipt->warehouse->systemLocation(LocationType::Receiving);

        if ($receiving === null) {
            throw ReceivingException::noReceivingLocation((string) $receipt->warehouse?->name);
        }

        $lots = ReceiptLineLot::query()
            ->whereHas('receiptLine', fn ($lines) => $lines->where('receipt_id', $receipt->getKey()))
            ->where('location_id', $receiving->getKey())
            ->whereNotNull('lot_id')
            ->with(['receiptLine.product', 'lot'])
            ->get();

        $openLotIds = PutawayTask::query()
            ->whereIn('receipt_line_lot_id', $lots->pluck('id')->all())
            ->whereIn('status', [PutawayTaskStatus::Pending->value, PutawayTaskStatus::InProgress->value])
            ->pluck('receipt_line_lot_id')
            ->all();

        $created = 0;

        foreach ($lots as $lot) {
            if (in_array($lot->getKey(), $openLotIds, true)) {
                continue;
            }

            $product = $lot->receiptLine->product;
            $suggested = $product !== null
                ? $this->suggester->suggest($product, $receipt->warehouse, (float) $lot->qty_base)
                : null;

            PutawayTask::query()->create([
                'receipt_line_lot_id' => $lot->getKey(),
                'source_type' => $receipt->getMorphClass(),
                'source_id' => $receipt->getKey(),
                'product_id' => $lot->receiptLine->product_id,
                'lot_id' => $lot->lot_id,
                'pallet_id' => $lot->pallet_id,
                'from_location_id' => $receiving->getKey(),
                'suggested_location_id' => $suggested?->getKey(),
                'qty_base' => $lot->qty_base,
                'status' => PutawayTaskStatus::Pending,
            ]);

            $created++;
        }

        return $created;
    }

    /**
     * Completes a task by scanning the bin. Moves the stock with a PutAway movement and fires PutawayCompleted.
     *
     * @throws ReceivingException
     */
    public function complete(User $user, PutawayTask $task, string $binCode): PutawayTask
    {
        Gate::forUser($user)->authorize('perform_putaway');

        $bin = $this->resolveBin($binCode);

        return DB::transaction(function () use ($user, $task, $bin): PutawayTask {
            $locked = PutawayTask::query()->whereKey($task->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->status->isOpen()) {
                throw ReceivingException::putawayNotOpen();
            }

            $product = Product::query()->findOrFail($locked->product_id);
            $problem = $this->suggester->binProblem($bin, $product, (float) $locked->qty_base, $locked->getKey());

            if ($problem !== null) {
                throw ReceivingException::binNotAccepted($bin->code, $problem);
            }

            $this->inventory->move(new MovementData(
                type: MovementType::PutAway,
                product: $product,
                lot: $locked->lot()->firstOrFail(),
                qty: (float) $locked->qty_base,
                user: $user,
                fromLocation: $locked->fromLocation()->firstOrFail(),
                toLocation: $bin,
                fromStatus: StockStatus::Available,
                toStatus: StockStatus::Available,
                fromPallet: $this->palletOrNull($locked->pallet_id),
                toPallet: $this->palletOrNull($locked->pallet_id),
                notes: "Put away to {$bin->code}",
                occurredAt: now(),
            ));

            $locked->forceFill([
                'confirmed_location_id' => $bin->getKey(),
                'status' => PutawayTaskStatus::Done,
                'completed_by' => $user->getKey(),
                'completed_at' => now(),
            ])->save();

            event(new PutawayCompleted($locked));

            return $locked;
        });
    }

    /**
     * Assigns a task to a warehouse user, or clears the assignment with null. Reassigning is the same call.
     */
    public function assign(User $user, PutawayTask $task, ?User $assignee): PutawayTask
    {
        Gate::forUser($user)->authorize('assign_putaway_task');

        $task->forceFill(['assigned_to' => $assignee?->getKey()])->save();

        return $task->refresh();
    }

    /**
     * Cancels an open task. The stock stays where it is until another task or a transfer moves it.
     *
     * @throws ReceivingException
     */
    public function cancel(User $user, PutawayTask $task): PutawayTask
    {
        Gate::forUser($user)->authorize('assign_putaway_task');

        if (! $task->status->isOpen()) {
            throw ReceivingException::putawayNotOpen();
        }

        $task->forceFill(['status' => PutawayTaskStatus::Cancelled])->save();

        return $task->refresh();
    }

    /**
     * The location a scan refers to, by its barcode or its code.
     *
     * @throws ReceivingException
     */
    public function resolveBin(string $code): Location
    {
        $code = trim($code);

        $bin = Location::query()
            ->where('barcode', $code)
            ->orWhere('code', $code)
            ->first();

        if ($bin === null) {
            throw ReceivingException::unknownBin($code);
        }

        return $bin;
    }

    private function palletOrNull(?int $palletId): ?Pallet
    {
        return $palletId === null ? null : Pallet::query()->find($palletId);
    }
}
