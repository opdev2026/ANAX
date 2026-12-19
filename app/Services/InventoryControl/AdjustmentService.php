<?php

namespace App\Services\InventoryControl;

use App\Enums\AdjustmentState;
use App\Enums\ApprovalRuleKey;
use App\Enums\MovementType;
use App\Events\StockAdjustmentPosted;
use App\Models\ApprovalRequest;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\ReasonCode;
use App\Models\StockAdjustment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Approvals\ApprovalService;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;

/**
 * Manual adjustments: create a draft with its lines, price them at lot cost, submit for approval, and post the
 * movements once approved. Stock does not move at any step before the approval is granted.
 */
class AdjustmentService
{
    public function __construct(
        private InventoryService $inventory,
        private ApprovalService $approvals,
    ) {}

    /**
     * Opens a draft. Its lines are saved by the caller's relation and priced with priceLines().
     *
     * @param  array<string, mixed>  $attributes  warehouse_id, reason_code_id, notes
     */
    public function create(User $user, array $attributes): StockAdjustment
    {
        Gate::forUser($user)->authorize('create_stock_adjustment');

        return StockAdjustment::query()->create([
            'warehouse_id' => $attributes['warehouse_id'],
            'state' => AdjustmentState::Draft,
            'reason_code_id' => $attributes['reason_code_id'] ?? null,
            'notes' => $attributes['notes'] ?? null,
            'total_value_cents' => 0,
            'requested_by' => $user->getKey(),
            'created_by' => $user->getKey(),
        ]);
    }

    /**
     * Opens a draft with its lines in one transaction, then prices them. Each line carries product, lot, location, the
     * quantity change and an optional reason (the header reason applies when a line has none).
     *
     * @param  array<string, mixed>  $attributes  warehouse_id, reason_code_id, notes
     * @param  list<array<string, mixed>>  $lines  product_id, lot_id, location_id, pallet_id, qty_delta, reason_code_id, note
     *
     * @throws InventoryControlException
     */
    public function createWithLines(User $user, array $attributes, array $lines): StockAdjustment
    {
        return DB::transaction(function () use ($user, $attributes, $lines): StockAdjustment {
            $adjustment = $this->create($user, $attributes);

            foreach ($lines as $line) {
                $adjustment->lines()->create([
                    'product_id' => $line['product_id'],
                    'lot_id' => $line['lot_id'] ?? null,
                    'location_id' => $line['location_id'] ?? null,
                    'pallet_id' => $line['pallet_id'] ?? null,
                    'qty_delta' => $line['qty_delta'],
                    'reason_code_id' => $line['reason_code_id'] ?? $attributes['reason_code_id'] ?? null,
                    'note' => $line['note'] ?? null,
                ]);
            }

            return $this->priceLines($adjustment);
        });
    }

    /**
     * Prices every line at its lot's cost (average cost when the lot has none) and sets the header total to the sum of
     * the absolute values, which is what the approval limit is checked against.
     *
     * @throws InventoryControlException
     */
    public function priceLines(StockAdjustment $adjustment): StockAdjustment
    {
        if ($adjustment->state !== AdjustmentState::Draft) {
            throw InventoryControlException::invalidState('adjustment', $adjustment->state->getLabel());
        }

        $adjustment->load(['lines.lot', 'lines.product']);
        $total = 0;

        foreach ($adjustment->lines as $line) {
            $unitCost = (int) ($line->lot?->unit_cost_cents ?? $line->product?->average_cost_cents ?? 0);
            $value = (int) round((float) $line->qty_delta * $unitCost);

            $line->forceFill(['unit_cost_cents' => $unitCost, 'value_cents' => $value])->save();
            $total += abs($value);
        }

        $adjustment->forceFill(['total_value_cents' => $total])->save();

        return $adjustment->refresh();
    }

    /**
     * One-line adjustment from the warehouse page: scan, quantity, reason, photo, then submit.
     *
     * @throws InventoryControlException
     */
    public function quickAdjustment(User $user, Warehouse $warehouse, Lot $lot, Location $location, float $delta, ReasonCode $reason, ?string $note = null, ?Pallet $pallet = null, ?SymfonyUploadedFile $photo = null): StockAdjustment
    {
        Gate::forUser($user)->authorize('create_stock_adjustment');

        if ($delta === 0.0) {
            throw InventoryControlException::quantityNotPositive();
        }

        if ($location->warehouse_id !== $warehouse->getKey()) {
            throw InventoryControlException::locationNotInWarehouse($location->code, $warehouse->name);
        }

        $adjustment = DB::transaction(function () use ($user, $warehouse, $lot, $location, $delta, $reason, $note, $pallet): StockAdjustment {
            $adjustment = $this->create($user, [
                'warehouse_id' => $warehouse->getKey(),
                'reason_code_id' => $reason->getKey(),
                'notes' => $note,
            ]);

            $adjustment->lines()->create([
                'product_id' => $lot->product_id,
                'lot_id' => $lot->getKey(),
                'location_id' => $location->getKey(),
                'pallet_id' => $pallet?->getKey(),
                'qty_delta' => $delta,
                'reason_code_id' => $reason->getKey(),
                'note' => $note,
            ]);

            return $this->priceLines($adjustment);
        });

        if ($photo !== null) {
            $adjustment->addMedia($photo)->toMediaCollection('photos');
        }

        return $this->submit($user, $adjustment);
    }

    /**
     * Sends the adjustment to approval. Refused without lines, or without a photo where a reason needs one.
     *
     * @throws InventoryControlException
     */
    public function submit(User $user, StockAdjustment $adjustment): StockAdjustment
    {
        Gate::forUser($user)->authorize('create_stock_adjustment');

        return DB::transaction(function () use ($user, $adjustment): StockAdjustment {
            $locked = StockAdjustment::query()->whereKey($adjustment->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->state->canTransitionTo(AdjustmentState::PendingApproval)) {
                throw InventoryControlException::invalidState('adjustment', $locked->state->getLabel());
            }

            $locked->load(['lines.reasonCode', 'reasonCode']);

            if ($locked->lines->isEmpty()) {
                throw InventoryControlException::noLines('adjustment');
            }

            $needsPhoto = $locked->lines->contains(fn ($line): bool => (bool) ($line->reasonCode ?? $locked->reasonCode)?->requires_photo);

            if ($needsPhoto && $locked->getMedia('photos')->isEmpty()) {
                throw InventoryControlException::photoRequired();
            }

            $this->priceLines($locked);
            $locked->refresh();

            $locked->forceFill(['state' => AdjustmentState::PendingApproval])->save();

            $this->approvals->request($locked, ApprovalRuleKey::StockAdjustmentOverValue, $user, (int) $locked->total_value_cents, null, [
                'adjustment' => $locked->number,
                'lines' => $locked->lines->count(),
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Manager or Owner approves the adjustment's pending approval request. The listener then posts it.
     *
     * @throws InventoryControlException
     */
    public function approve(User $approver, StockAdjustment $adjustment): StockAdjustment
    {
        Gate::forUser($approver)->authorize('approve_stock_adjustment');

        $request = $this->pendingRequest($adjustment);
        $this->approvals->approve($request, $approver);

        return $adjustment->refresh();
    }

    /**
     * @throws InventoryControlException
     */
    public function reject(User $approver, StockAdjustment $adjustment, string $reason): StockAdjustment
    {
        Gate::forUser($approver)->authorize('approve_stock_adjustment');

        $request = $this->pendingRequest($adjustment);
        $this->approvals->reject($request, $approver, $reason);

        return $adjustment->refresh();
    }

    /**
     * Called by the approval listener once the approval is granted: moves the stock and marks the adjustment Posted.
     *
     * @throws InventoryControlException
     */
    public function postApproved(User $approver, StockAdjustment $adjustment): StockAdjustment
    {
        $event = DB::transaction(function () use ($approver, $adjustment): StockAdjustmentPosted {
            $locked = StockAdjustment::query()->whereKey($adjustment->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== AdjustmentState::PendingApproval) {
                throw InventoryControlException::invalidState('adjustment', $locked->state->getLabel());
            }

            $locked->load(['lines.lot', 'lines.product', 'lines.location', 'lines.pallet', 'lines.reasonCode', 'reasonCode']);

            $postings = [];

            foreach ($locked->lines as $line) {
                if ($line->lot === null) {
                    throw InventoryControlException::lotRequired($line->product->sku);
                }

                $reason = $line->reasonCode ?? $locked->reasonCode;

                $this->inventory->adjust($approver, $line->lot, $line->location, (float) $line->qty_delta, MovementType::Adjustment, [
                    'pallet' => $line->pallet,
                    'reason' => $reason,
                    'source' => $locked,
                    'notes' => $line->note ?? $locked->notes,
                ]);

                $postings[] = [
                    'reason_code_id' => $reason?->getKey(),
                    'gl_account_code' => $reason?->gl_account_code,
                    'value_cents' => (int) $line->value_cents,
                    'qty' => (float) $line->qty_delta,
                ];
            }

            $locked->forceFill([
                'state' => AdjustmentState::Posted,
                'approved_by' => $approver->getKey(),
                'approved_at' => now(),
                'posted_at' => now(),
            ])->save();

            return new StockAdjustmentPosted($locked->refresh(), $postings);
        });

        event($event);

        return $event->adjustment;
    }

    /**
     * Called by the approval listener when the approval is refused.
     */
    public function markRejected(StockAdjustment $adjustment): void
    {
        StockAdjustment::query()
            ->whereKey($adjustment->getKey())
            ->where('state', AdjustmentState::PendingApproval->value)
            ->update(['state' => AdjustmentState::Rejected->value, 'updated_at' => now()]);
    }

    /**
     * @throws InventoryControlException
     */
    private function pendingRequest(StockAdjustment $adjustment): ApprovalRequest
    {
        if ($adjustment->state !== AdjustmentState::PendingApproval) {
            throw InventoryControlException::invalidState('adjustment', $adjustment->state->getLabel());
        }

        $request = $adjustment->pendingApproval();

        if ($request === null) {
            throw InventoryControlException::invalidState('adjustment', $adjustment->state->getLabel());
        }

        return $request;
    }
}
