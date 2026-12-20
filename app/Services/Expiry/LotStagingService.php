<?php

namespace App\Services\Expiry;

use App\Enums\LocationType;
use App\Enums\LotStage;
use App\Enums\StockStatus;
use App\Events\LotExpired;
use App\Events\LotStageChanged;
use App\Models\Location;
use App\Models\Lot;
use App\Models\LotStageHistory;
use App\Models\Product;
use App\Models\StockBalance;
use App\Models\User;
use App\Services\Alerts\ManagerAlertService;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\ReservationService;
use App\Settings\InventorySettings;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Moves lots through their stages from days to expiry and runs the expiry consequences: reservations released, expired
 * stock moved to the warehouse's EXP location. Every stage change is written to lot_stage_histories. Stock moves go
 * through InventoryService only.
 *
 * Idempotent: running it again on the same day changes nothing that already changed. Frozen bins are skipped and
 * retried on the next run.
 */
class LotStagingService
{
    /** Stages the nightly job recomputes. Quarantine, WrittenOff and Depleted are never restaged. */
    private const array RESTAGED = [
        LotStage::Available,
        LotStage::ShortDated,
        LotStage::Closeout,
        LotStage::Expired,
    ];

    public function __construct(
        private InventoryService $inventory,
        private ManagerAlertService $alerts,
    ) {}

    /**
     * Nightly run: restages every dated lot, moves expired stock to EXP, closes lots with no stock left and raises the
     * expiry-approaching alerts.
     *
     * @return array{staged: int, expired: int, skipped: int, closed: int, alerted: int}
     */
    public function stageNightly(User $user): array
    {
        $counts = ['staged' => 0, 'expired' => 0, 'skipped' => 0, 'closed' => 0, 'alerted' => 0];

        Lot::query()
            ->with('product.category')
            ->whereIn('stage', array_map(fn (LotStage $stage): string => $stage->value, self::RESTAGED))
            ->whereNotNull('expires_on')
            ->chunkById(200, function (Collection $lots) use ($user, &$counts): void {
                foreach ($lots as $lot) {
                    if ($this->restage($user, $lot, LotStageHistory::REASON_NIGHTLY)) {
                        $counts['staged']++;
                    }
                }
            });

        Lot::query()
            ->with('product')
            ->where('stage', LotStage::Expired->value)
            ->whereHas('balances', fn (Builder $balances) => $balances
                ->whereIn('status', [StockStatus::Available->value, StockStatus::OnHold->value])
                ->where('qty_on_hand', '>', 0))
            ->chunkById(200, function (Collection $lots) use ($user, &$counts): void {
                foreach ($lots as $lot) {
                    $counts['expired']++;
                    $counts['skipped'] += $this->expireLot($user, $lot)['skipped'];
                }
            });

        Lot::query()
            ->whereIn('stage', array_map(fn (LotStage $stage): string => $stage->value, self::RESTAGED))
            ->whereDoesntHave('balances', fn (Builder $balances) => $balances->where('qty_on_hand', '>', 0))
            ->chunkById(200, function (Collection $lots) use ($user, &$counts): void {
                foreach ($lots as $lot) {
                    $to = $lot->stage === LotStage::Expired ? LotStage::WrittenOff : LotStage::Depleted;
                    $this->changeStage($user, $lot, $to, LotStageHistory::REASON_NIGHTLY, $lot->days_to_expiry);
                    $counts['closed']++;
                }
            });

        $counts['alerted'] = $this->alertApproachingExpiry();

        return $counts;
    }

    /**
     * Recomputes one lot's stage. Returns true when the stage changed. A Closeout lot stays in Closeout on the nightly
     * run until it expires or is sold; a forced run (expiry correction) recomputes it.
     */
    public function restage(User $user, Lot $lot, string $reason, bool $force = false): bool
    {
        $days = $lot->days_to_expiry;

        if ($days === null) {
            // Without an expiry date only an expired lot can come back: a corrected date cleared it.
            return $force && $lot->stage === LotStage::Expired
                && $this->changeStage($user, $lot, LotStage::Available, $reason, null);
        }

        $target = $lot->stageFor($days, $lot->product?->category);

        if (! $force && $lot->stage === LotStage::Closeout && in_array($target, [LotStage::ShortDated, LotStage::Available], true)) {
            $target = LotStage::Closeout;
        }

        if ($target === $lot->stage) {
            return false;
        }

        return $this->changeStage($user, $lot, $target, $reason, $days);
    }

    /**
     * After an expiry correction: recomputes the stage at once, logs it, and runs the expiry consequences if the new date
     * has passed. Called by InventoryService::correctLotExpiry inside its transaction.
     */
    public function restageAfterCorrection(User $user, Lot $lot): void
    {
        $lot->loadMissing('product.category');

        $this->restage($user, $lot, LotStageHistory::REASON_EXPIRY_CORRECTION, force: true);

        if ($lot->stage === LotStage::Expired) {
            $this->expireLot($user, $lot);
        }
    }

    /**
     * Manual decision to sell a lot as closeout: stage Closeout now, closeout price per base unit, sold as is.
     *
     * @throws ExpiryCloseoutException
     */
    public function moveToCloseout(User $user, Lot $lot, ?int $closeoutPriceCents = null): Lot
    {
        Gate::forUser($user)->authorize('move_lot_to_closeout');

        if (! $lot->stage->isSellable()) {
            throw ExpiryCloseoutException::notInCloseout($lot->lot_number);
        }

        $this->changeStage($user, $lot, LotStage::Closeout, LotStageHistory::REASON_MANUAL, $lot->days_to_expiry);

        $lot->forceFill([
            'is_sold_as_is' => true,
            'closeout_price_cents' => $closeoutPriceCents ?? $lot->closeout_price_cents,
        ])->save();

        return $lot->refresh();
    }

    /**
     * An expired lot: releases its reservations and moves every balance that is still sellable or on hold to the EXP
     * location of its warehouse, with the status changed to Expired. A balance in a frozen bin is skipped (counted) and
     * tried again on the next run. Idempotent: once moved there is nothing left to move.
     *
     * @return array{moved: int, skipped: int}
     */
    public function expireLot(User $user, Lot $lot): array
    {
        return DB::transaction(function () use ($user, $lot): array {
            $this->inventory->lockProduct(Product::query()->findOrFail($lot->product_id));
            $lockedLot = $this->inventory->lockLot($lot);

            app(ReservationService::class)->releaseForLot($lockedLot, 'expired');

            $moved = 0;
            $skipped = 0;

            $balances = StockBalance::query()
                ->where('lot_id', $lockedLot->getKey())
                ->whereIn('status', [StockStatus::Available->value, StockStatus::OnHold->value])
                ->where('qty_on_hand', '>', 0)
                ->orderBy('id')
                ->get();

            foreach ($balances as $balance) {
                $from = Location::query()->findOrFail($balance->location_id);

                if ($from->type === LocationType::Expired) {
                    continue;
                }

                $expLocation = Location::query()
                    ->where('warehouse_id', $from->warehouse_id)
                    ->where('type', LocationType::Expired->value)
                    ->first();

                if ($expLocation === null) {
                    $skipped++;

                    continue;
                }

                try {
                    $this->inventory->transfer($user, $lockedLot, $from, $expLocation, (float) $balance->qty_on_hand, [
                        'status' => $balance->status,
                        'to_status' => StockStatus::Expired,
                        'pallet' => $balance->pallet_id,
                        'notes' => 'Expired lot moved to EXP',
                    ]);

                    $moved++;
                } catch (InventoryException) {
                    $skipped++;
                }
            }

            return ['moved' => $moved, 'skipped' => $skipped];
        });
    }

    /**
     * Expiry-approaching alerts at each configured day count. Once per lot and day count (cached for two days), so a
     * second run the same day alerts nobody again.
     */
    public function alertApproachingExpiry(): int
    {
        $sent = 0;

        foreach (app(InventorySettings::class)->expiry_alert_days as $days) {
            Lot::query()
                ->with('product')
                ->whereDate('expires_on', now()->addDays((int) $days)->toDateString())
                ->whereHas('balances', fn (Builder $balances) => $balances->where('qty_on_hand', '>', 0))
                ->chunkById(200, function (Collection $lots) use ($days, &$sent): void {
                    foreach ($lots as $lot) {
                        if (! Cache::add("expiry-alert:{$lot->getKey()}:{$days}", true, now()->addDays(2))) {
                            continue;
                        }

                        $this->alerts->notifyRoles(
                            ['owner', 'manager', 'inventory'],
                            'Expiry approaching',
                            "Lot {$lot->lot_number} ({$lot->product?->name}) expires in {$days} days.",
                        );

                        $sent++;
                    }
                });
        }

        return $sent;
    }

    /**
     * Writes the stage change and its history row, then fires LotStageChanged (and LotExpired on the way into Expired).
     * Expired lots are then handled by expireLot().
     */
    private function changeStage(User $user, Lot $lot, LotStage $to, string $reason, ?int $days): bool
    {
        $from = $lot->stage;

        DB::transaction(function () use ($user, $lot, $to, $reason, $days, $from): void {
            $this->inventory->lockProduct(Product::query()->findOrFail($lot->product_id));
            $this->inventory->lockLot($lot);

            LotStageHistory::query()->create([
                'lot_id' => $lot->getKey(),
                'from_stage' => $from,
                'to_stage' => $to,
                'days_to_expiry' => $days,
                'reason' => $reason,
                'user_id' => $user->getKey(),
            ]);

            $lot->forceFill(['stage' => $to, 'stage_changed_at' => now()])->save();
        });

        event(new LotStageChanged($lot, $from, $to, $reason));

        if ($to === LotStage::Expired) {
            event(new LotExpired($lot));
            $this->expireLot($user, $lot);
        }

        return true;
    }
}
