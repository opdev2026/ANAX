<?php

namespace App\Services\Closeout;

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Enums\LotStage;
use App\Enums\StockStatus;
use App\Enums\WriteDownState;
use App\Events\NrvWritedownApproved;
use App\Models\ApprovalRequest;
use App\Models\Lot;
use App\Models\NrvWritedown;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\Approvals\ApprovalService;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Inventory\CostingService;
use App\Services\Inventory\InventoryService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * NRV write-downs. A lot whose expected selling price (its markdown or closeout price per base unit) is below its unit
 * cost gets a proposal of (cost - NRV) x qty. The proposal goes through the approvals engine. On approval the lot's
 * carrying cost moves to NRV through CostingService, and NrvWritedownApproved hands the journal to Phase 13.
 */
class NrvWritedownService
{
    public function __construct(
        private ApprovalService $approvals,
        private InventoryService $inventory,
        private CostingService $costing,
    ) {}

    /**
     * Nightly: proposes write-downs for every lot in closeout or under a markdown that holds stock.
     *
     * @return int Proposals created.
     */
    public function proposeNightly(): int
    {
        $created = 0;

        Lot::query()
            ->with('product')
            ->where(fn (Builder $priced) => $priced
                ->where('stage', LotStage::Closeout->value)
                ->orWhereHas('markdowns', fn (Builder $markdowns) => $markdowns->effective()))
            ->whereHas('balances', fn (Builder $balances) => $this->openStock($balances))
            ->chunkById(200, function (Collection $lots) use (&$created): void {
                foreach ($lots as $lot) {
                    if ($this->propose($lot) !== null) {
                        $created++;
                    }
                }
            });

        return $created;
    }

    /**
     * Proposes a write-down for one lot, or returns null when there is nothing to write down or a proposal is open.
     * The request is raised by the system (no requester), so no approver is excluded.
     */
    public function propose(Lot $lot): ?NrvWritedown
    {
        $nrvPerUnit = $lot->effectiveBasePriceCents();
        $unitCost = (int) $lot->unit_cost_cents;

        if ($nrvPerUnit === null || $nrvPerUnit >= $unitCost) {
            return null;
        }

        $qty = (float) StockBalance::query()
            ->where('lot_id', $lot->getKey())
            ->where(fn (Builder $balances) => $this->openStock($balances))
            ->sum('qty_on_hand');

        if ($qty <= 0) {
            return null;
        }

        $open = NrvWritedown::query()
            ->where('lot_id', $lot->getKey())
            ->where('state', WriteDownState::Proposed->value)
            ->exists();

        if ($open) {
            return null;
        }

        return DB::transaction(function () use ($lot, $unitCost, $nrvPerUnit, $qty): NrvWritedown {
            $writedown = NrvWritedown::query()->create([
                'lot_id' => $lot->getKey(),
                'qty_base' => $qty,
                'unit_cost_cents' => $unitCost,
                'nrv_per_unit_cents' => $nrvPerUnit,
                'writedown_cents' => (int) round(($unitCost - $nrvPerUnit) * $qty),
                'state' => WriteDownState::Proposed,
                'proposed_at' => now(),
            ]);

            $this->approvals->request($writedown, ApprovalRuleKey::NrvWritedown, null, (int) $writedown->writedown_cents, null, [
                'lot' => $lot->lot_number,
                'unit_cost_cents' => $unitCost,
                'nrv_per_unit_cents' => $nrvPerUnit,
                'qty_base' => $qty,
            ]);

            return $writedown;
        });
    }

    /**
     * Approves the proposal through the approvals engine. The approval listener then posts it.
     *
     * @throws ExpiryCloseoutException
     */
    public function approve(User $approver, NrvWritedown $writedown): NrvWritedown
    {
        Gate::forUser($approver)->authorize('approve_nrv_writedown');

        $this->approvals->approve($this->pendingRequest($writedown), $approver);

        return $writedown->refresh();
    }

    /**
     * @throws ExpiryCloseoutException
     */
    public function reject(User $approver, NrvWritedown $writedown, string $reason): NrvWritedown
    {
        Gate::forUser($approver)->authorize('approve_nrv_writedown');

        $this->approvals->reject($this->pendingRequest($writedown), $approver, $reason);

        return $writedown->refresh();
    }

    /**
     * Called by the auto-discovered ApplyExpiryApprovalDecision listener for every decided approval.
     */
    public function applyDecision(ApprovalRequest $request): void
    {
        if ($request->approvable_type !== (new NrvWritedown)->getMorphClass() || $request->rule_key !== ApprovalRuleKey::NrvWritedown) {
            return;
        }

        $writedown = NrvWritedown::query()->findOrFail($request->approvable_id);

        if ($request->status === ApprovalStatus::Approved) {
            $this->post($writedown, User::query()->findOrFail($request->decided_by));

            return;
        }

        if ($request->status === ApprovalStatus::Rejected) {
            NrvWritedown::query()
                ->whereKey($writedown->getKey())
                ->where('state', WriteDownState::Proposed->value)
                ->update(['state' => WriteDownState::Rejected->value, 'updated_at' => now()]);
        }
    }

    /**
     * Lowers the lot's carrying cost to NRV: the product's average through CostingService (spread over stock on hand),
     * the lot's unit cost to the NRV per unit. Then fires NrvWritedownApproved.
     *
     * @throws ExpiryCloseoutException
     */
    private function post(NrvWritedown $writedown, User $approver): void
    {
        DB::transaction(function () use ($writedown, $approver): void {
            $locked = NrvWritedown::query()->whereKey($writedown->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== WriteDownState::Proposed) {
                throw ExpiryCloseoutException::writeDownNotOpen();
            }

            $lot = Lot::query()->findOrFail($locked->lot_id);
            $product = $this->inventory->lockProduct(Product::query()->findOrFail($lot->product_id));
            $this->inventory->lockLot($lot);

            // Stock may have sold, or the lot cost changed, since the proposal: write down only what is on hand now.
            $lot->refresh();
            $unitCost = (int) $lot->unit_cost_cents;
            $nrvPerUnit = (int) $locked->nrv_per_unit_cents;
            $qty = (float) StockBalance::query()
                ->where('lot_id', $lot->getKey())
                ->where(fn (Builder $balances) => $this->openStock($balances))
                ->sum('qty_on_hand');
            $writedownCents = $nrvPerUnit < $unitCost ? (int) round(($unitCost - $nrvPerUnit) * $qty) : 0;

            if ($writedownCents > 0) {
                $this->costing->applyLandedCostAdjustment($product, -$writedownCents);
                $lot->forceFill(['unit_cost_cents' => $nrvPerUnit])->save();
            }

            $locked->forceFill([
                'qty_base' => $qty,
                'unit_cost_cents' => $unitCost,
                'writedown_cents' => $writedownCents,
                'state' => WriteDownState::Posted,
                'approved_by' => $approver->getKey(),
                'approved_at' => now(),
            ])->save();

            event(new NrvWritedownApproved($locked->refresh(), $approver));
        });
    }

    /**
     * @param  Builder<StockBalance>  $balances
     * @return Builder<StockBalance>
     */
    private function openStock(Builder $balances): Builder
    {
        return $balances
            ->whereIn('status', [StockStatus::Available->value, StockStatus::OnHold->value])
            ->where('qty_on_hand', '>', 0);
    }

    /**
     * @throws ExpiryCloseoutException
     */
    private function pendingRequest(NrvWritedown $writedown): ApprovalRequest
    {
        return $writedown->pendingApproval() ?? throw ExpiryCloseoutException::writeDownNotOpen();
    }
}
