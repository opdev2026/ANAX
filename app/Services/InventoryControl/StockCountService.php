<?php

namespace App\Services\InventoryControl;

use App\Enums\AbcClass;
use App\Enums\ApprovalRuleKey;
use App\Enums\CostingMethod;
use App\Enums\CountLineStatus;
use App\Enums\MovementType;
use App\Enums\StockCountState;
use App\Enums\StockCountType;
use App\Enums\StockStatus;
use App\Events\CountVarianceFlagged;
use App\Events\StockCountPosted;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\ReasonCode;
use App\Models\StockBalance;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Approvals\ApprovalService;
use App\Services\Inventory\CostingService;
use App\Services\Inventory\InventoryService;
use App\Settings\InventorySettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Stock counts: schedule, start (snapshot and freeze), blind recording, recounts by a different person, review, the
 * Owner or Manager approval, and posting one CountAdjustment per variance line. Expected quantities live only in
 * stock_count_lines and are never returned to a counter.
 */
class StockCountService
{
    public function __construct(
        private InventoryService $inventory,
        private CostingService $costing,
        private ApprovalService $approvals,
        private InventorySettings $settings,
    ) {}

    /**
     * Schedules a count in the Scheduled state. Assignments are saved by the caller's relation.
     *
     * @param  array<string, mixed>  $attributes  warehouse_id, type, scope, is_blind, freeze_movements, scheduled_for, notes, assigned_user_ids
     */
    public function schedule(User $user, array $attributes): StockCount
    {
        Gate::forUser($user)->authorize('create_stock_count');

        return DB::transaction(function () use ($user, $attributes): StockCount {
            $count = StockCount::query()->create([
                'warehouse_id' => $attributes['warehouse_id'],
                'type' => $attributes['type'],
                'state' => StockCountState::Scheduled,
                'scope' => $this->normalisedScope($attributes['scope'] ?? []),
                'is_blind' => (bool) ($attributes['is_blind'] ?? true),
                'freeze_movements' => (bool) ($attributes['freeze_movements'] ?? false),
                'scheduled_for' => $attributes['scheduled_for'] ?? now()->toDateString(),
                'total_variance_value_cents' => 0,
                'notes' => $attributes['notes'] ?? null,
                'created_by' => $user->getKey(),
            ]);

            foreach (array_unique(array_map('intval', $attributes['assigned_user_ids'] ?? [])) as $assignedUserId) {
                $count->assignments()->create(['user_id' => $assignedUserId]);
            }

            return $count;
        });
    }

    /**
     * Snapshots the expected quantity of every bin x product x lot x pallet in scope into lines, sets Counting, and
     * freezes the bins when the count freezes movements. An opening count starts from zero and adds no lines.
     *
     * @throws InventoryControlException
     */
    public function start(User $user, StockCount $count): StockCount
    {
        Gate::forUser($user)->authorize('start_stock_count');

        return DB::transaction(function () use ($count): StockCount {
            $locked = StockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();

            $this->assertCanMove($locked, StockCountState::Counting);

            $rows = $locked->type->startsFromZero() ? [] : $this->snapshotRows($locked);

            if ($rows !== []) {
                StockCountLine::query()->insert($rows);
            }

            $frozenIds = [];

            if ($locked->freeze_movements) {
                $locationIds = collect($rows)->pluck('location_id')->unique()->values()->all();

                if ($locationIds !== []) {
                    $frozenIds = Location::query()
                        ->whereKey($locationIds)
                        ->where('is_frozen', false)
                        ->pluck('id')
                        ->map(fn ($id): int => (int) $id)
                        ->all();

                    Location::query()->whereKey($frozenIds)->update(['is_frozen' => true, 'updated_at' => now()]);
                }
            }

            $locked->forceFill([
                'state' => StockCountState::Counting,
                'started_at' => now(),
                'frozen_location_ids' => $frozenIds,
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * A counter scans the bin, the product, the lot or pallet, and the quantity they see. The first count of a line is
     * recorded blind; if it is outside tolerance the line is flagged for a recount by someone else.
     *
     * @throws InventoryControlException
     */
    public function recordCount(User $user, StockCount $count, Location $bin, Product $product, ?Lot $lot, ?Pallet $pallet, float $countedQty): StockCountLine
    {
        Gate::forUser($user)->authorize('record_stock_count');

        if ($countedQty < 0) {
            throw InventoryControlException::quantityNotPositive();
        }

        return DB::transaction(function () use ($user, $count, $bin, $product, $lot, $pallet, $countedQty): StockCountLine {
            $locked = StockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== StockCountState::Counting) {
                throw InventoryControlException::invalidState('count', $locked->state->getLabel());
            }

            if ($bin->warehouse_id !== $locked->warehouse_id) {
                throw InventoryControlException::locationNotInWarehouse($bin->code, $locked->warehouse()->value('name') ?? '');
            }

            if ($product->is_lot_tracked && $lot === null) {
                throw InventoryControlException::lotRequired($product->sku);
            }

            $line = $this->findOrAddLine($locked, $bin, $product, $lot, $pallet);

            if ($line->status === CountLineStatus::Final) {
                throw InventoryControlException::notCountable();
            }

            if ($line->status === CountLineStatus::Recount && $line->counted_by !== null) {
                throw InventoryControlException::needsRecount();
            }

            if ($line->counted_by !== null && (int) $line->counted_by !== $user->getKey()) {
                throw InventoryControlException::alreadyCounted();
            }

            $line->forceFill([
                'counted_qty' => round($countedQty, 4),
                'counted_by' => $user->getKey(),
                'counted_at' => now(),
                'status' => CountLineStatus::Counted,
            ]);

            $flagged = $this->isOutsideTolerance((float) $line->expected_qty, round($countedQty, 4), (int) $line->unit_cost_cents);

            if ($flagged) {
                $line->forceFill(['status' => CountLineStatus::Recount]);
            }

            $line->save();

            if ($flagged) {
                event(new CountVarianceFlagged($line));
            }

            return $line->refresh();
        });
    }

    /**
     * Second count of a flagged line. Must be a different person from the first counter.
     *
     * @throws InventoryControlException
     */
    public function recordRecount(User $user, StockCountLine $line, float $recountQty): StockCountLine
    {
        Gate::forUser($user)->authorize('record_stock_count');

        return DB::transaction(function () use ($user, $line, $recountQty): StockCountLine {
            $locked = StockCountLine::query()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();
            $count = StockCount::query()->findOrFail($locked->stock_count_id);

            if ($count->state !== StockCountState::Counting) {
                throw InventoryControlException::invalidState('count', $count->state->getLabel());
            }

            if ($locked->status !== CountLineStatus::Recount) {
                throw InventoryControlException::notCountable();
            }

            if ((int) $locked->counted_by === $user->getKey()) {
                throw InventoryControlException::recountBySameCounter();
            }

            if ($locked->recount_assigned_to !== null && (int) $locked->recount_assigned_to !== $user->getKey()) {
                throw InventoryControlException::recountAssignedElsewhere();
            }

            $final = round($recountQty, 4);

            $locked->forceFill([
                'recount_qty' => $final,
                'recounted_by' => $user->getKey(),
                'recounted_at' => now(),
                'final_qty' => $final,
                'status' => CountLineStatus::Final,
            ]);

            $this->refreshVariance($locked);
            $locked->save();

            return $locked->refresh();
        });
    }

    /**
     * Manager sends a flagged or counted line to a different counter for a recount. Moves a Review count back to Counting.
     *
     * @throws InventoryControlException
     */
    public function requestRecount(User $manager, StockCountLine $line, User $recounter): StockCountLine
    {
        Gate::forUser($manager)->authorize('start_stock_count');

        return DB::transaction(function () use ($line, $recounter): StockCountLine {
            $locked = StockCountLine::query()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();
            $count = StockCount::query()->lockForUpdate()->findOrFail($locked->stock_count_id);

            if (! in_array($count->state, [StockCountState::Counting, StockCountState::Review], true)) {
                throw InventoryControlException::invalidState('count', $count->state->getLabel());
            }

            if ($locked->counted_by === null || $locked->status === CountLineStatus::Final) {
                throw InventoryControlException::noCountedQuantity();
            }

            if ((int) $locked->counted_by === $recounter->getKey()) {
                throw InventoryControlException::recountBySameCounter();
            }

            if (! $recounter->can('record_stock_count')) {
                throw InventoryControlException::recountAssignedElsewhere();
            }

            $locked->forceFill([
                'status' => CountLineStatus::Recount,
                'recount_assigned_to' => $recounter->getKey(),
                'recount_qty' => null,
            ])->save();

            if ($count->state === StockCountState::Review) {
                $count->forceFill(['state' => StockCountState::Counting, 'review_at' => null])->save();
            }

            return $locked->refresh();
        });
    }

    /**
     * Manager accepts a counted quantity as final, without a recount.
     *
     * @throws InventoryControlException
     */
    public function acceptCount(User $manager, StockCountLine $line): StockCountLine
    {
        Gate::forUser($manager)->authorize('start_stock_count');

        return DB::transaction(function () use ($line): StockCountLine {
            $locked = StockCountLine::query()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->counted_qty === null) {
                throw InventoryControlException::noCountedQuantity();
            }

            if ($locked->status === CountLineStatus::Final) {
                throw InventoryControlException::notCountable();
            }

            $locked->forceFill(['final_qty' => $locked->counted_qty, 'status' => CountLineStatus::Final]);
            $this->refreshVariance($locked);
            $locked->save();

            return $locked->refresh();
        });
    }

    /**
     * Every line has a count and none is waiting for a recount: lines are finalised from their counted quantity, the
     * variance is worked out and the count moves to Review.
     *
     * @throws InventoryControlException
     */
    public function submitForReview(User $user, StockCount $count): StockCount
    {
        Gate::forUser($user)->authorize('start_stock_count');

        return DB::transaction(function () use ($count): StockCount {
            $locked = StockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== StockCountState::Counting) {
                throw InventoryControlException::invalidState('count', $locked->state->getLabel());
            }

            $open = StockCountLine::query()
                ->where('stock_count_id', $locked->getKey())
                ->where(fn ($query) => $query
                    ->whereNull('counted_qty')
                    ->orWhere('status', CountLineStatus::Recount->value))
                ->count();

            if ($open > 0) {
                throw InventoryControlException::linesNotCounted($open);
            }

            // One statement per set, so the cost of submitting does not grow with the number of lines.
            StockCountLine::query()
                ->where('stock_count_id', $locked->getKey())
                ->where('status', CountLineStatus::Counted->value)
                ->update([
                    'final_qty' => DB::raw('counted_qty'),
                    'status' => CountLineStatus::Final->value,
                    'variance_qty' => DB::raw('counted_qty - expected_qty'),
                    'variance_value_cents' => DB::raw('ROUND((counted_qty - expected_qty) * COALESCE(unit_cost_cents, 0))'),
                    'updated_at' => now(),
                ]);

            $total = (int) StockCountLine::query()
                ->where('stock_count_id', $locked->getKey())
                ->sum('variance_value_cents');

            $locked->forceFill([
                'state' => StockCountState::Review,
                'review_at' => now(),
                'total_variance_value_cents' => $total,
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Manager gives a variance line its reason code (Adjustment reasons: damage, expiry, theft, count variance...).
     *
     * @throws InventoryControlException
     */
    public function setLineReason(User $manager, StockCountLine $line, ?ReasonCode $reason): StockCountLine
    {
        Gate::forUser($manager)->authorize('start_stock_count');

        $locked = StockCountLine::query()->whereKey($line->getKey())->firstOrFail();
        $count = StockCount::query()->findOrFail($locked->stock_count_id);

        if ($count->state !== StockCountState::Review) {
            throw InventoryControlException::invalidState('count', $count->state->getLabel());
        }

        $locked->forceFill(['reason_code_id' => $reason?->getKey()])->save();

        return $locked->refresh();
    }

    /**
     * Approves a reviewed count. A total variance above the adjustment approval limit goes to the approval engine
     * (the Owner decides); otherwise the approver's own decision approves it here.
     *
     * @throws InventoryControlException
     */
    public function approve(User $user, StockCount $count): StockCount
    {
        Gate::forUser($user)->authorize('approve_count_variance');

        return DB::transaction(function () use ($user, $count): StockCount {
            $locked = StockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== StockCountState::Review) {
                throw InventoryControlException::invalidState('count', $locked->state->getLabel());
            }

            $variances = StockCountLine::query()
                ->where('stock_count_id', $locked->getKey())
                ->where('variance_qty', '!=', 0);

            if ((clone $variances)->whereNull('reason_code_id')->exists()) {
                throw InventoryControlException::variancesNeedReason();
            }

            $absoluteValue = (int) (clone $variances)->sum(DB::raw('ABS(variance_value_cents)'));

            if ($absoluteValue > (int) $this->settings->adjustment_approval_value_cents) {
                if ($locked->isAwaitingApproval()) {
                    throw InventoryControlException::approvalAlreadyRequested();
                }

                $this->approvals->request($locked, ApprovalRuleKey::CountVariance, $user, $absoluteValue, null, [
                    'stock_count' => $locked->number,
                    'variance_value_cents' => $absoluteValue,
                ]);

                return $locked->refresh();
            }

            $locked->forceFill([
                'state' => StockCountState::Approved,
                'approved_by' => $user->getKey(),
                'approved_at' => now(),
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Called by the approval listener when the owner approves a count over the limit.
     */
    public function markApprovedByDecision(StockCount $count, int $approverId): void
    {
        DB::transaction(function () use ($count, $approverId): void {
            $locked = StockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== StockCountState::Review) {
                return;
            }

            $locked->forceFill([
                'state' => StockCountState::Approved,
                'approved_by' => $approverId,
                'approved_at' => now(),
            ])->save();
        });
    }

    /**
     * Posts one CountAdjustment per variance line (OpeningBalance for an opening count), releases the frozen bins and
     * marks the count Posted. Bins are released first so the count's own movements are not refused by its freeze.
     *
     * @throws InventoryControlException
     */
    public function post(User $user, StockCount $count): StockCount
    {
        Gate::forUser($user)->authorize('post_stock_count');

        $event = DB::transaction(function () use ($user, $count): StockCountPosted {
            $locked = StockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== StockCountState::Approved) {
                throw InventoryControlException::invalidState('count', $locked->state->getLabel());
            }

            $this->releaseFrozenLocations($locked);

            $postings = [];
            $lines = StockCountLine::query()
                ->where('stock_count_id', $locked->getKey())
                ->where('status', CountLineStatus::Final->value)
                ->where('variance_qty', '!=', 0)
                ->with(['product', 'lot', 'location', 'pallet', 'reasonCode'])
                ->get();

            foreach ($lines as $line) {
                $postings[] = $this->postLine($user, $locked, $line);
            }

            $locked->forceFill([
                'state' => StockCountState::Posted,
                'posted_at' => now(),
            ])->save();

            return new StockCountPosted($locked->refresh(), $postings);
        });

        event($event);

        return $event->stockCount;
    }

    /**
     * Cancels an open count (scheduled, counting, review or approved) and releases its frozen bins.
     *
     * @throws InventoryControlException
     */
    public function cancel(User $user, StockCount $count): StockCount
    {
        Gate::forUser($user)->authorize('cancel_stock_count');

        return DB::transaction(function () use ($count): StockCount {
            $locked = StockCount::query()->whereKey($count->getKey())->lockForUpdate()->firstOrFail();

            if (! $locked->state->canTransitionTo(StockCountState::Cancelled)) {
                throw InventoryControlException::invalidState('count', $locked->state->getLabel());
            }

            $this->releaseFrozenLocations($locked);

            $locked->forceFill(['state' => StockCountState::Cancelled])->save();

            return $locked->refresh();
        });
    }

    /**
     * Proposes a cycle count for one ABC class in one warehouse (scheduled job). No gate: the job acts for the system.
     */
    public function proposeCycleCount(Warehouse $warehouse, AbcClass $class, CarbonInterface $on): StockCount
    {
        return StockCount::query()->create([
            'warehouse_id' => $warehouse->getKey(),
            'type' => StockCountType::Cycle,
            'state' => StockCountState::Scheduled,
            'scope' => $this->normalisedScope(['abc' => [$class->value]]),
            'is_blind' => true,
            'freeze_movements' => true,
            'scheduled_for' => $on->toDateString(),
            'total_variance_value_cents' => 0,
            'notes' => 'Proposed cycle count (class '.$class->getLabel().')',
        ]);
    }

    /**
     * Proposes the cycle counts that are due (scheduled job): for each warehouse and ABC class, a count when the class was
     * last counted longer ago than its interval (A monthly, B quarterly, C twice a year) and none is already open.
     *
     * @return int Number of counts proposed.
     */
    public function proposeDueCycleCounts(CarbonInterface $on): int
    {
        $proposed = 0;

        Warehouse::query()->active()->get()->each(function (Warehouse $warehouse) use ($on, &$proposed): void {
            foreach (AbcClass::cases() as $class) {
                $openExists = StockCount::query()
                    ->where('warehouse_id', $warehouse->getKey())
                    ->where('type', StockCountType::Cycle->value)
                    ->whereIn('state', [StockCountState::Scheduled->value, StockCountState::Counting->value, StockCountState::Review->value, StockCountState::Approved->value])
                    ->get(['scope'])
                    ->contains(fn (StockCount $count): bool => in_array($class->value, $count->scope['abc'] ?? [], true));

                if ($openExists) {
                    continue;
                }

                $lastPosted = StockCount::query()
                    ->where('warehouse_id', $warehouse->getKey())
                    ->where('type', StockCountType::Cycle->value)
                    ->where('state', StockCountState::Posted->value)
                    ->orderByDesc('posted_at')
                    ->limit(200)
                    ->get(['scope', 'posted_at'])
                    ->first(fn (StockCount $count): bool => in_array($class->value, $count->scope['abc'] ?? [], true));

                $due = $lastPosted === null
                    || $lastPosted->posted_at === null
                    || $lastPosted->posted_at->lte($on->copy()->subMonths($class->countIntervalMonths()));

                if ($due) {
                    $this->proposeCycleCount($warehouse, $class, $on);
                    $proposed++;
                }
            }
        });

        return $proposed;
    }

    /**
     * Counted lines of a bin for the counter's sheet: no expected quantity, no variance, no cost.
     *
     * @return Collection<int, StockCountLine>
     */
    public function binLines(StockCount $count, Location $bin): Collection
    {
        return StockCountLine::query()
            ->where('stock_count_id', $count->getKey())
            ->where('location_id', $bin->getKey())
            ->with(['product:id,sku,name', 'lot:id,lot_number,expires_on', 'pallet:id,code'])
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array<string, mixed>
     */
    private function normalisedScope(array $scope): array
    {
        return [
            'zones' => array_values(array_map('intval', $scope['zones'] ?? [])),
            'categories' => array_values(array_map('intval', $scope['categories'] ?? [])),
            'abc' => array_values(array_map(fn ($class): string => $class instanceof AbcClass ? $class->value : (string) $class, $scope['abc'] ?? [])),
            'locations' => array_values(array_map('intval', $scope['locations'] ?? [])),
            'products' => array_values(array_map('intval', $scope['products'] ?? [])),
        ];
    }

    /**
     * @throws InventoryControlException
     */
    private function assertCanMove(StockCount $count, StockCountState $next): void
    {
        if (! $count->state->canTransitionTo($next)) {
            throw InventoryControlException::invalidState('count', $count->state->getLabel());
        }
    }

    /**
     * Expected quantities for the count's scope: Available balances above zero, grouped to bin x product x lot x pallet
     * x variant. One query; the rows are ready to insert.
     *
     * @return list<array<string, mixed>>
     */
    private function snapshotRows(StockCount $count): array
    {
        $scope = $count->scope ?? [];

        $query = StockBalance::query()
            ->join('locations', 'locations.id', '=', 'stock_balances.location_id')
            ->join('products', 'products.id', '=', 'stock_balances.product_id')
            ->join('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->leftJoin('product_abc_classes', function ($join) use ($count): void {
                $join->on('product_abc_classes.product_id', '=', 'stock_balances.product_id')
                    ->where('product_abc_classes.warehouse_id', '=', $count->warehouse_id)
                    ->whereNull('product_abc_classes.deleted_at');
            })
            ->where('stock_balances.warehouse_id', $count->warehouse_id)
            ->where('stock_balances.status', StockStatus::Available->value)
            ->where('stock_balances.qty_on_hand', '>', 0)
            ->whereNull('stock_balances.deleted_at')
            ->when(! empty($scope['zones'] ?? []), fn ($q) => $q->whereIn('locations.zone_id', $scope['zones']))
            ->when(! empty($scope['locations'] ?? []), fn ($q) => $q->whereIn('stock_balances.location_id', $scope['locations']))
            ->when(! empty($scope['products'] ?? []), fn ($q) => $q->whereIn('stock_balances.product_id', $scope['products']))
            ->when(! empty($scope['categories'] ?? []), fn ($q) => $q->whereIn('products.category_id', $scope['categories']))
            ->when(! empty($scope['abc'] ?? []), fn ($q) => $q->whereIn('product_abc_classes.abc_class', $scope['abc']));

        $fifo = $this->costing->method() === CostingMethod::Fifo;

        $rows = $query
            ->groupBy(
                'stock_balances.location_id',
                'stock_balances.product_id',
                'stock_balances.product_variant_id',
                'stock_balances.lot_id',
                'stock_balances.pallet_id',
                'products.average_cost_cents',
                'lots.unit_cost_cents',
            )
            ->get([
                'stock_balances.location_id',
                'stock_balances.product_id',
                'stock_balances.product_variant_id',
                'stock_balances.lot_id',
                'stock_balances.pallet_id',
                'products.average_cost_cents',
                'lots.unit_cost_cents',
                DB::raw('SUM(stock_balances.qty_on_hand) AS expected_qty'),
            ]);

        $now = now();

        return $rows->map(fn ($row): array => [
            'stock_count_id' => $count->getKey(),
            'location_id' => (int) $row->location_id,
            'product_id' => (int) $row->product_id,
            'product_variant_id' => $row->product_variant_id,
            'lot_id' => (int) $row->lot_id,
            'pallet_id' => $row->pallet_id,
            'expected_qty' => round((float) $row->expected_qty, 4),
            'unit_cost_cents' => $fifo ? (int) $row->unit_cost_cents : (int) $row->average_cost_cents,
            'status' => CountLineStatus::Pending->value,
            'is_unexpected' => false,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();
    }

    /**
     * The line for this bin x product x lot x pallet, or a new unexpected one when the count did not expect it.
     */
    private function findOrAddLine(StockCount $count, Location $bin, Product $product, ?Lot $lot, ?Pallet $pallet): StockCountLine
    {
        $line = StockCountLine::query()
            ->where('stock_count_id', $count->getKey())
            ->where('location_id', $bin->getKey())
            ->where('product_id', $product->getKey())
            ->when($lot !== null, fn ($q) => $q->where('lot_id', $lot->getKey()), fn ($q) => $q->whereNull('lot_id'))
            ->when($pallet !== null, fn ($q) => $q->where('pallet_id', $pallet->getKey()), fn ($q) => $q->whereNull('pallet_id'))
            ->lockForUpdate()
            ->first();

        if ($line !== null) {
            return $line;
        }

        return StockCountLine::query()->create([
            'stock_count_id' => $count->getKey(),
            'location_id' => $bin->getKey(),
            'product_id' => $product->getKey(),
            'lot_id' => $lot?->getKey(),
            'pallet_id' => $pallet?->getKey(),
            'expected_qty' => 0,
            'unit_cost_cents' => $lot?->unit_cost_cents ?? (int) $product->average_cost_cents,
            'status' => CountLineStatus::Pending,
            'is_unexpected' => true,
        ]);
    }

    /**
     * Outside tolerance when the variance is above the percent of expected stock or worth more than the value tolerance.
     */
    private function isOutsideTolerance(float $expected, float $counted, int $unitCostCents): bool
    {
        $variance = abs($counted - $expected);

        if ($variance <= 0) {
            return false;
        }

        $percentLimit = $expected > 0
            ? $expected * ((float) $this->settings->count_tolerance_percent / 100)
            : 0.0;

        $valueLimitQty = $unitCostCents > 0 ? (int) $this->settings->count_tolerance_value_cents / $unitCostCents : 0.0;

        return $variance > max($percentLimit, $valueLimitQty) + 0.00005;
    }

    /**
     * Recomputes a line's variance qty and value from its final quantity.
     */
    private function refreshVariance(StockCountLine $line): void
    {
        $final = (float) $line->final_qty;
        $expected = (float) $line->expected_qty;
        $line->forceFill([
            'variance_qty' => round($final - $expected, 4),
            'variance_value_cents' => (int) round(($final - $expected) * (int) $line->unit_cost_cents),
        ]);
    }

    /**
     * Writes one CountAdjustment (or OpeningBalance) for a variance line and returns the posting for Phase 13.
     *
     * @return array{reason_code_id: int|null, gl_account_code: string|null, value_cents: int, qty: float}
     *
     * @throws InventoryControlException
     */
    private function postLine(User $user, StockCount $count, StockCountLine $line): array
    {
        $variance = (float) $line->variance_qty;
        $valueCents = (int) $line->variance_value_cents;
        $attributes = [
            'reason' => $line->reasonCode,
            'source' => $count,
            'notes' => 'Count '.$count->number,
            'pallet' => $line->pallet,
        ];

        if ($count->type->startsFromZero()) {
            $this->inventory->openingBalance($user, $line->product, $line->location, (float) $line->final_qty, (int) $line->unit_cost_cents, [
                'lot_number' => $line->lot?->lot_number,
                'expires_on' => $line->lot?->expires_on,
                'pallet' => $line->pallet,
                'source' => $count,
                'notes' => 'Opening count '.$count->number,
            ]);
        } elseif ($line->lot_id !== null) {
            $this->inventory->adjust($user, $line->lot, $line->location, $variance, MovementType::CountAdjustment, $attributes);
        } elseif ($variance > 0) {
            $this->inventory->receiveAs(MovementType::CountAdjustment, $user, $line->product, $line->location, $variance, (int) $line->unit_cost_cents, [
                'pallet' => $line->pallet,
                'source' => $count,
                'reason' => $line->reasonCode,
                'notes' => 'Count '.$count->number,
            ]);
        } else {
            $this->requireLot($line);
        }

        return [
            'reason_code_id' => $line->reason_code_id,
            'gl_account_code' => $line->reasonCode?->gl_account_code,
            'value_cents' => $valueCents,
            'qty' => $variance,
        ];
    }

    /**
     * @throws InventoryControlException
     */
    private function requireLot(StockCountLine $line): void
    {
        if ($line->lot === null) {
            throw InventoryControlException::lotRequired($line->product->sku);
        }
    }

    /**
     * Unfreezes the bins this count froze. Locations frozen by someone else are not in the list and stay frozen.
     */
    private function releaseFrozenLocations(StockCount $count): void
    {
        $ids = $count->frozen_location_ids ?? [];

        if ($ids !== []) {
            Location::query()->whereKey($ids)->update(['is_frozen' => false, 'updated_at' => now()]);
        }
    }
}
