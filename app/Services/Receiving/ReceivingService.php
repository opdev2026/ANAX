<?php

namespace App\Services\Receiving;

use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Enums\BarcodeType;
use App\Enums\LabelType;
use App\Enums\LocationType;
use App\Enums\LotStage;
use App\Enums\MovementType;
use App\Enums\PurchaseOrderState;
use App\Enums\PutawayTaskStatus;
use App\Enums\ReceiptLineOutcome;
use App\Enums\ReceiptState;
use App\Enums\StockStatus;
use App\Events\GoodsReceived;
use App\Events\ReceivingDiscrepancyFound;
use App\Events\ShortShelfLifeReceived;
use App\Models\ApprovalRequest;
use App\Models\LandedCostAllocation;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\PutawayTask;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\ReceiptLineLot;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Approvals\ApprovalService;
use App\Services\Costing\LandedCostService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\PalletService;
use App\Services\Labels\LabelPrintService;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Warehouse\PutawayService;
use App\Settings\ReceivingSettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\File\File;

/**
 * Receiving against purchase orders: scanning lines, lots, damage, confirmation (tolerance, shelf life, stock, PO
 * quantities, put-away tasks, labels, estimated landed cost), voiding, and the Manager decisions that gate them.
 *
 * Stock moves only through InventoryService and PO quantities only through PurchaseOrderService. Money is cents.
 * Quantities are pieces (base unit): a carton of 24 is 24 pieces.
 */
class ReceivingService
{
    private const float QUANTITY_EPSILON = 0.00005;

    public function __construct(
        private InventoryService $inventory,
        private PurchaseOrderService $purchaseOrders,
        private ApprovalService $approvals,
        private PalletService $pallets,
        private PutawayService $putaway,
        private LandedCostService $landedCost,
        private LabelPrintService $labels,
    ) {}

    /**
     * Orders a receipt can be raised against: Sent or partly received. Newest first.
     *
     * @return Collection<int, PurchaseOrder>
     */
    public function receivableOrders(?string $search = null, int $limit = 50): Collection
    {
        return PurchaseOrder::query()
            ->whereIn('state', [PurchaseOrderState::Sent->value, PurchaseOrderState::PartlyReceived->value])
            ->with('vendor')
            ->when(filled($search), fn ($query) => $query->where(fn ($inner) => $inner
                ->where('number', 'like', '%'.$search.'%')
                ->orWhereHas('vendor', fn ($vendor) => $vendor->where('name', 'like', '%'.$search.'%'))))
            ->orderBy('number')
            ->limit($limit)
            ->get();
    }

    /**
     * Opens a draft receipt against an order. Refused unless the order is Sent or partly received.
     *
     * @param  array<string, mixed>  $attributes  vendor_packing_slip, received_at, notes
     *
     * @throws ReceivingException
     */
    public function startReceipt(User $user, PurchaseOrder $purchaseOrder, array $attributes = []): Receipt
    {
        Gate::forUser($user)->authorize('create_receipt');

        return DB::transaction(function () use ($user, $purchaseOrder, $attributes): Receipt {
            $order = PurchaseOrder::query()->whereKey($purchaseOrder->getKey())->lockForUpdate()->firstOrFail();

            if (! $order->state->isOpenForReceiving()) {
                throw ReceivingException::purchaseOrderNotReceivable($order->state->value);
            }

            return Receipt::query()->create([
                'purchase_order_id' => $order->getKey(),
                'vendor_id' => $order->vendor_id,
                'warehouse_id' => $order->warehouse_id,
                'state' => ReceiptState::Draft,
                'vendor_packing_slip' => $attributes['vendor_packing_slip'] ?? null,
                'received_at' => $attributes['received_at'] ?? now(),
                'received_by' => $user->getKey(),
                'has_discrepancy' => false,
                'notes' => $attributes['notes'] ?? null,
                'estimated_charges_cents' => 0,
                'actual_charges_cents' => 0,
            ]);
        });
    }

    /**
     * Scans one item: the barcode gives the product and unit, the quantity is in that unit. Adds to the matching
     * order line, or starts an unplanned line that needs Manager approval.
     *
     * @throws ReceivingException
     */
    public function scanItem(User $user, Receipt $receipt, string $barcode, float $uomQty): ReceiptLine
    {
        Gate::forUser($user)->authorize('create_receipt');

        if ($uomQty <= 0) {
            throw ReceivingException::quantityNotPositive();
        }

        $productBarcode = $this->barcodeOrFail($barcode);
        $unit = $productBarcode->unit;
        $product = $unit->product;

        return DB::transaction(function () use ($user, $receipt, $productBarcode, $unit, $product, $uomQty): ReceiptLine {
            $locked = $this->lockDraft($receipt);
            $qtyBase = $product->convertToBase($unit, $uomQty);
            $orderLine = $this->orderLineFor($locked, $product);

            if ($orderLine !== null) {
                $line = $locked->lines()->where('purchase_order_line_id', $orderLine->getKey())->first()
                    ?? ReceiptLine::query()->create([
                        'receipt_id' => $locked->getKey(),
                        'purchase_order_line_id' => $orderLine->getKey(),
                        'product_id' => $product->getKey(),
                        'product_variant_id' => $productBarcode->product_variant_id,
                        'product_unit_id' => $orderLine->product_unit_id,
                        'uom_qty' => 0,
                        'qty_base' => 0,
                        'qty_damaged_base' => 0,
                        'unit_cost_cents' => $this->baseUnitCost($orderLine),
                        'is_unplanned' => false,
                        'over_receipt_base' => 0,
                        'outcome' => ReceiptLineOutcome::Accepted,
                    ]);
            } else {
                $line = $locked->lines()->where('is_unplanned', true)->where('product_id', $product->getKey())->first();

                if ($line === null) {
                    $line = ReceiptLine::query()->create([
                        'receipt_id' => $locked->getKey(),
                        'purchase_order_line_id' => null,
                        'product_id' => $product->getKey(),
                        'product_variant_id' => $productBarcode->product_variant_id,
                        'product_unit_id' => $unit->getKey(),
                        'uom_qty' => 0,
                        'qty_base' => 0,
                        'qty_damaged_base' => 0,
                        'unit_cost_cents' => (int) ($product->last_cost_cents ?? $product->standard_cost_cents ?? 0),
                        'is_unplanned' => true,
                        'over_receipt_base' => 0,
                        'outcome' => ReceiptLineOutcome::Accepted,
                    ]);

                    $this->approvals->request($line, ApprovalRuleKey::OverReceipt, $user, null, null, [
                        'reason' => 'Item not on the purchase order',
                        'sku' => $product->sku,
                        'qty_base' => $qtyBase,
                    ]);
                }
            }

            $line->loadMissing('unit');
            $newBase = round((float) $line->qty_base + $qtyBase, 4);

            $line->forceFill([
                'qty_base' => $newBase,
                'uom_qty' => round($newBase / (float) ($line->unit ?? $unit)->factor, 4),
            ])->save();

            return $line->refresh();
        });
    }

    /**
     * Adds a lot (vendor lot number and expiry) to a line. A line may have several lots.
     *
     * @throws ReceivingException
     */
    public function addLot(User $user, ReceiptLine $line, float $qtyBase, ?string $lotNumber = null, ?CarbonInterface $expiresOn = null): ReceiptLineLot
    {
        Gate::forUser($user)->authorize('create_receipt');

        if ($qtyBase <= 0) {
            throw ReceivingException::quantityNotPositive();
        }

        return DB::transaction(function () use ($line, $qtyBase, $lotNumber, $expiresOn): ReceiptLineLot {
            $this->lockDraft(Receipt::query()->findOrFail($line->receipt_id));
            $product = Product::query()->findOrFail($line->product_id);
            $min = $this->minShelfLifeFor($product);
            $days = $expiresOn !== null ? $this->shelfLifeDays($expiresOn) : null;

            return ReceiptLineLot::query()->create([
                'receipt_line_id' => $line->getKey(),
                'lot_number' => filled($lotNumber) ? trim($lotNumber) : null,
                'expires_on' => $expiresOn?->toDateString(),
                'qty_base' => round($qtyBase, 4),
                'shelf_life_days' => $days,
                'is_below_min_shelf_life' => $min !== null && $days !== null && $days < $min,
                'location_id' => null,
            ]);
        });
    }

    /**
     * Records damaged units on a line. The damage photo is attached to the receipt with attachFile().
     *
     * @throws ReceivingException
     */
    public function recordDamage(User $user, ReceiptLine $line, float $damagedBase, ?string $note = null): ReceiptLine
    {
        Gate::forUser($user)->authorize('create_receipt');

        return DB::transaction(function () use ($line, $damagedBase, $note): ReceiptLine {
            $this->lockDraft(Receipt::query()->findOrFail($line->receipt_id));
            $current = ReceiptLine::query()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();

            if ($damagedBase < 0 || $damagedBase > (float) $current->qty_base + self::QUANTITY_EPSILON) {
                throw ReceivingException::damageExceedsReceived($this->label($current));
            }

            $current->forceFill([
                'qty_damaged_base' => round($damagedBase, 4),
                'discrepancy_note' => filled($note) ? trim($note) : 'Damaged on receipt',
            ])->save();

            return $current->refresh();
        });
    }

    /**
     * Attaches a file (damage photo or vendor paperwork) to a draft or confirmed receipt.
     */
    public function attachFile(User $user, Receipt $receipt, string $collection, File|string $file): void
    {
        Gate::forUser($user)->authorize('create_receipt');

        $receipt->addMedia($file)->toMediaCollection($collection);
    }

    /**
     * Creates an internal barcode for a product unit that has none, and queues its label. Used when the vendor's
     * barcode is wrong or missing.
     */
    public function createInternalBarcode(User $user, ProductUnit $unit): ProductBarcode
    {
        Gate::forUser($user)->authorize('manage_barcodes');

        $unit->loadMissing('product');

        $barcode = ProductBarcode::query()->create([
            'product_unit_id' => $unit->getKey(),
            'barcode' => 'INT'.strtoupper(Str::random(8)),
            'type' => BarcodeType::Internal,
            'is_primary' => false,
        ]);

        $this->labels->queue($user, LabelType::Internal, $barcode, [
            'title' => (string) $unit->product->name,
            'barcode' => $barcode->barcode,
            'lines' => ['Internal label for '.$unit->product->sku],
        ]);

        return $barcode;
    }

    /**
     * Confirms a draft receipt. Refused while any over-receipt or unplanned line still waits for a Manager decision;
     * those requests are opened here, outside the transaction, so they survive the refusal.
     *
     * @throws ReceivingException
     */
    public function confirm(User $user, Receipt $receipt): Receipt
    {
        Gate::forUser($user)->authorize('confirm_receipt');

        if ($receipt->state !== ReceiptState::Draft) {
            throw ReceivingException::receiptNotDraft();
        }

        $waiting = $this->requestOverReceiptApprovals($receipt, $user);

        if ($waiting !== []) {
            throw ReceivingException::awaitingApproval($waiting);
        }

        $outcome = DB::transaction(fn (): array => $this->confirmLocked($user, $receipt));

        foreach ($outcome['shortLots'] as $shortLot) {
            event(new ShortShelfLifeReceived($shortLot));
        }

        if ($outcome['discrepancies'] !== []) {
            event(new ReceivingDiscrepancyFound($outcome['receipt'], $outcome['discrepancies']));
        }

        return $outcome['receipt'];
    }

    /**
     * Voids a confirmed receipt that nothing has moved on from. Reverses its stock, takes the quantity back off the
     * order and cancels its estimated landed charges.
     *
     * @throws ReceivingException
     */
    public function voidReceipt(User $user, Receipt $receipt, string $reason): Receipt
    {
        Gate::forUser($user)->authorize('void_receipt');

        if (trim($reason) === '') {
            throw ReceivingException::reasonRequired();
        }

        return DB::transaction(function () use ($user, $receipt, $reason): Receipt {
            $locked = Receipt::query()->whereKey($receipt->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== ReceiptState::Confirmed) {
                throw ReceivingException::receiptNotConfirmed();
            }

            $locked->loadMissing('lines.purchaseOrderLine');

            $lotIds = ReceiptLineLot::query()
                ->whereHas('receiptLine', fn ($lines) => $lines->where('receipt_id', $locked->getKey()))
                ->whereNotNull('lot_id')
                ->pluck('lot_id')
                ->unique()
                ->all();

            $movedOn = StockMovement::query()
                ->whereIn('lot_id', $lotIds)
                ->where('type', '!=', MovementType::Receipt->value)
                ->exists();

            if ($movedOn) {
                throw ReceivingException::receiptMovedFurther();
            }

            $movements = StockMovement::query()
                ->where('source_type', $locked->getMorphClass())
                ->where('source_id', $locked->getKey())
                ->where('type', MovementType::Receipt->value)
                ->get();

            foreach ($movements as $movement) {
                $this->inventory->reverse($user, $movement, $reason);
            }

            foreach ($locked->lines as $line) {
                $recorded = $line->outcome === ReceiptLineOutcome::SetAside || $line->purchase_order_line_id === null
                    ? 0.0
                    : max(0.0, (float) $line->qty_base - (float) $line->over_receipt_base);

                if ($recorded > 0) {
                    $this->purchaseOrders->reverseReceipt(PurchaseOrderLine::query()->findOrFail($line->purchase_order_line_id), $recorded);
                }
            }

            PutawayTask::query()
                ->whereIn('receipt_line_lot_id', ReceiptLineLot::query()->whereHas('receiptLine', fn ($lines) => $lines->where('receipt_id', $locked->getKey()))->pluck('id'))
                ->whereIn('status', [PutawayTaskStatus::Pending->value, PutawayTaskStatus::InProgress->value])
                ->update(['status' => PutawayTaskStatus::Cancelled->value]);

            LandedCostAllocation::query()
                ->where('receipt_id', $locked->getKey())
                ->update(['is_superseded' => true]);

            $locked->forceFill([
                'state' => ReceiptState::Voided,
                'voided_by' => $user->getKey(),
                'voided_at' => now(),
                'void_reason' => trim($reason),
            ])->save();

            return $locked->refresh();
        });
    }

    /**
     * Manager decision on a short-shelf-life lot. Accepting needs a closeout price; rejecting needs a reason. The
     * stock moves when the decision is recorded (see applyApprovalDecision).
     *
     * @throws ReceivingException
     */
    public function decideShortShelfLife(User $user, ReceiptLineLot $lot, bool $accept, ?int $closeoutPriceCents = null, ?string $reason = null): ApprovalRequest
    {
        Gate::forUser($user)->authorize('approve_short_shelf_life_acceptance');

        $pending = ApprovalRequest::query()
            ->where('approvable_type', $lot->getMorphClass())
            ->where('approvable_id', $lot->getKey())
            ->where('rule_key', ApprovalRuleKey::ShortShelfLifeAcceptance->value)
            ->pending()
            ->first();

        if ($pending === null) {
            throw ReceivingException::decisionNotPending();
        }

        if ($accept) {
            if ($closeoutPriceCents === null || $closeoutPriceCents <= 0) {
                throw ReceivingException::closeoutPriceRequired();
            }

            return DB::transaction(function () use ($user, $lot, $pending, $closeoutPriceCents): ApprovalRequest {
                Lot::query()->whereKey($lot->lot_id)->update(['closeout_price_cents' => $closeoutPriceCents]);

                return $this->approvals->approve($pending, $user);
            });
        }

        if (blank($reason)) {
            throw ReceivingException::reasonRequiredForReject();
        }

        return $this->approvals->reject($pending, $user, trim((string) $reason));
    }

    /**
     * Applies a decided approval to receiving. Called by ApplyReceivingApprovalDecision for every decision.
     */
    public function applyApprovalDecision(ApprovalRequest $request): void
    {
        if ($request->approvable_type === (new ReceiptLine)->getMorphClass() && $request->rule_key === ApprovalRuleKey::OverReceipt) {
            if ($request->status !== ApprovalStatus::Rejected) {
                return;
            }

            $line = ReceiptLine::query()->with('receipt')->find($request->approvable_id);

            if ($line === null || $line->receipt->state !== ReceiptState::Draft) {
                return;
            }

            $line->forceFill([
                'outcome' => ReceiptLineOutcome::SetAside,
                'discrepancy_note' => 'Over-receipt rejected: set aside for return',
            ])->save();

            $line->receipt->forceFill(['has_discrepancy' => true])->save();

            return;
        }

        if ($request->approvable_type === (new ReceiptLineLot)->getMorphClass() && $request->rule_key === ApprovalRuleKey::ShortShelfLifeAcceptance) {
            $lot = ReceiptLineLot::query()->with(['receiptLine.receipt.warehouse', 'receiptLine.product'])->find($request->approvable_id);
            $decider = User::query()->findOrFail($request->decided_by);

            if ($lot === null) {
                return;
            }

            if ($request->status === ApprovalStatus::Approved) {
                $this->acceptShortShelfLife($decider, $lot);
            } elseif ($request->status === ApprovalStatus::Rejected) {
                $this->rejectShortShelfLife($decider, $lot);
            }
        }
    }

    /**
     * Opens over-receipt approvals for the lines that need one, outside any transaction. Returns the labels of the
     * lines still waiting. Rejected lines are set aside when the receipt is confirmed.
     *
     * @return list<string>
     */
    private function requestOverReceiptApprovals(Receipt $receipt, User $user): array
    {
        $receipt->loadMissing(['purchaseOrder.lines.unit', 'lines.product', 'lines.purchaseOrderLine']);

        $waiting = [];

        foreach ($receipt->lines as $line) {
            if ($line->outcome === ReceiptLineOutcome::SetAside) {
                continue;
            }

            $excess = $this->overReceiptFor($line, $receipt->purchaseOrder)['excess'];

            if (! $line->is_unplanned && $excess <= self::QUANTITY_EPSILON) {
                continue;
            }

            $request = $this->latestOverReceiptRequest($line);

            if ($request === null) {
                $this->approvals->request($line, ApprovalRuleKey::OverReceipt, $user, null, null, [
                    'reason' => $line->is_unplanned ? 'Item not on the purchase order' : 'Over the ordered quantity',
                    'sku' => $line->product?->sku,
                    'excess_base' => $excess,
                ]);
                $waiting[] = $this->label($line);
            } elseif (! in_array($request->status, [ApprovalStatus::Approved, ApprovalStatus::Rejected], true)) {
                $waiting[] = $this->label($line);
            }
        }

        return $waiting;
    }

    /**
     * The confirmation itself, run inside one transaction. Returns what the caller needs to fire events afterwards.
     *
     * @return array{receipt: Receipt, shortLots: list<ReceiptLineLot>, discrepancies: list<string>}
     */
    private function confirmLocked(User $user, Receipt $receipt): array
    {
        $locked = $this->lockDraft($receipt);
        $locked->loadMissing(['warehouse', 'purchaseOrder']);

        if ($locked->purchase_order_id === null) {
            throw ReceivingException::purchaseOrderNotReceivable('none');
        }

        $purchaseOrder = PurchaseOrder::query()->whereKey($locked->purchase_order_id)->lockForUpdate()->firstOrFail();

        if (! $purchaseOrder->state->isOpenForReceiving()) {
            throw ReceivingException::purchaseOrderNotReceivable($purchaseOrder->state->value);
        }

        $purchaseOrder->loadMissing('lines.unit');
        $locked->setRelation('purchaseOrder', $purchaseOrder);

        $warehouse = $locked->warehouse;
        $receiving = $this->systemLocation($warehouse->name, $warehouse->systemLocation(LocationType::Receiving));
        $quarantine = $this->systemLocation($warehouse->name, $warehouse->systemLocation(LocationType::Quarantine));
        $damaged = $this->systemLocation($warehouse->name, $warehouse->systemLocation(LocationType::Damaged));
        $returns = $this->systemLocation($warehouse->name, $warehouse->systemLocation(LocationType::Returns));

        $this->ensureImplicitLots($locked);

        $lines = $locked->lines()->with(['product', 'unit', 'purchaseOrderLine.unit', 'lots'])->get();

        $discrepancies = [];
        $shortLots = [];
        $hasDiscrepancy = false;

        foreach ($lines as $line) {
            if ($line->outcome === ReceiptLineOutcome::SetAside) {
                continue;
            }

            $label = $this->label($line);
            $product = $line->product;
            $qtyBase = (float) $line->qty_base;
            $lotTotal = (float) $line->lots->sum(fn (ReceiptLineLot $row): float => (float) $row->qty_base);

            if (abs($lotTotal - $qtyBase) > self::QUANTITY_EPSILON) {
                throw ReceivingException::lotsDoNotMatch($label, $qtyBase, $lotTotal);
            }

            $over = $this->overReceiptFor($line, $purchaseOrder);

            if ($line->is_unplanned || $over['excess'] > self::QUANTITY_EPSILON) {
                $request = $this->latestOverReceiptRequest($line);

                if ($request?->status === ApprovalStatus::Rejected) {
                    $line->forceFill([
                        'outcome' => ReceiptLineOutcome::SetAside,
                        'discrepancy_note' => 'Over-receipt rejected: set aside for return',
                    ])->save();
                    $discrepancies[] = "{$label} set aside (over-receipt rejected)";
                    $hasDiscrepancy = true;

                    continue;
                }
            }

            if ($line->is_unplanned) {
                $discrepancies[] = "{$label} is not on the purchase order";
                $hasDiscrepancy = true;
            }

            if (! $line->is_unplanned && $over['over'] > self::QUANTITY_EPSILON) {
                $discrepancies[] = "{$label} over by {$over['over']}";
                $hasDiscrepancy = true;
            }

            $line->forceFill(['over_receipt_base' => $over['over']])->save();

            $damagedRemaining = (float) $line->qty_damaged_base;

            if ($damagedRemaining > $qtyBase + self::QUANTITY_EPSILON) {
                throw ReceivingException::damageExceedsReceived($label);
            }

            $lineLotNumber = null;
            $lineHasLowShelfLife = false;

            foreach ($line->lots as $row) {
                $shelfLifeDays = $row->expires_on !== null ? $this->shelfLifeDays($row->expires_on) : null;
                $min = $this->minShelfLifeFor($product);
                $below = $min !== null && $shelfLifeDays !== null && $shelfLifeDays < $min;

                $rowDamaged = min((float) $row->qty_base, $damagedRemaining);
                $damagedRemaining -= $rowDamaged;
                $goodQty = round((float) $row->qty_base - $rowDamaged, 4);

                $pieces = [];

                if ($goodQty > self::QUANTITY_EPSILON) {
                    $pieces[] = [
                        'qty' => $goodQty,
                        'location' => $below ? $quarantine : $receiving,
                        'status' => $below ? StockStatus::Quarantine : StockStatus::Available,
                        'stage' => $below ? LotStage::Quarantine : LotStage::Available,
                        'damaged' => false,
                    ];
                }

                if ($rowDamaged > self::QUANTITY_EPSILON) {
                    $pieces[] = [
                        'qty' => round($rowDamaged, 4),
                        'location' => $damaged,
                        'status' => StockStatus::Damaged,
                        'stage' => $below ? LotStage::Quarantine : LotStage::Available,
                        'damaged' => true,
                    ];
                }

                foreach ($pieces as $index => $piece) {
                    $target = $index === 0 ? $row : ReceiptLineLot::query()->create([
                        'receipt_line_id' => $line->getKey(),
                        'lot_number' => $row->lot_number,
                        'expires_on' => $row->expires_on,
                        'qty_base' => $piece['qty'],
                        'shelf_life_days' => $shelfLifeDays,
                        'is_below_min_shelf_life' => $below,
                    ]);

                    $pallet = $piece['damaged'] ? null : $this->pallets->create($warehouse, $piece['location']);

                    $movement = $this->inventory->receive(
                        $user,
                        $product,
                        $piece['location'],
                        (float) $piece['qty'],
                        (int) $line->unit_cost_cents,
                        [
                            'lot_number' => $row->lot_number ?? $lineLotNumber,
                            'expires_on' => $row->expires_on,
                            'vendor_id' => $locked->vendor_id,
                            'product_variant_id' => $line->product_variant_id,
                            'stage' => $piece['stage'],
                            'status' => $piece['status'],
                            'pallet' => $pallet,
                            'source' => $locked,
                            'notes' => "Receipt {$locked->number}",
                            'occurred_at' => $locked->received_at,
                        ],
                    );

                    $lot = Lot::query()->findOrFail($movement->lot_id);

                    if ($row->lot_number === null) {
                        $lineLotNumber ??= $lot->lot_number;
                    }

                    $target->forceFill([
                        'lot_id' => $lot->getKey(),
                        'lot_number' => $lot->lot_number,
                        'qty_base' => $piece['qty'],
                        'pallet_id' => $pallet?->getKey(),
                        'location_id' => $piece['location']->getKey(),
                        'is_below_min_shelf_life' => $below && ! $piece['damaged'],
                        'shelf_life_days' => $shelfLifeDays,
                    ])->save();

                    Lot::query()->whereKey($lot->getKey())->whereNull('receipt_line_id')->update(['receipt_line_id' => $line->getKey()]);

                    if ($below && ! $piece['damaged']) {
                        $lineHasLowShelfLife = true;
                        $this->approvals->request($target, ApprovalRuleKey::ShortShelfLifeAcceptance, $user, null, null, [
                            'lot_number' => $lot->lot_number,
                            'expires_on' => $row->expires_on?->toDateString(),
                            'shelf_life_days' => $shelfLifeDays,
                            'min_shelf_life_days' => $min,
                        ]);
                        $shortLots[] = $target;
                        $discrepancies[] = "{$label} lot {$lot->lot_number} has {$shelfLifeDays} days of shelf life";
                        $hasDiscrepancy = true;
                    }
                }
            }

            $receivedBase = $qtyBase;
            $this->recordOnPurchaseOrder($line, $purchaseOrder, $receivedBase);

            $openAfter = $this->openAfterReceipt($line, $purchaseOrder);

            if ($openAfter > self::QUANTITY_EPSILON && ! $line->is_unplanned) {
                $discrepancies[] = "{$label} short by {$openAfter} (still on order)";
                $hasDiscrepancy = true;
            }

            if ((float) $line->qty_damaged_base > 0) {
                $discrepancies[] = "{$label} has {$line->qty_damaged_base} damaged";
                $hasDiscrepancy = true;
            }

            $line->forceFill([
                'outcome' => $this->lineOutcome($lineHasLowShelfLife, (float) $line->qty_damaged_base),
            ])->save();
        }

        $this->putaway->createTasksForReceipt($locked);
        $this->labels->queueReceiptLabels($locked, $user);
        $this->landedCost->allocateEstimates($locked);

        $lineValues = $this->lineValues($locked);

        $locked->forceFill([
            'state' => ReceiptState::Confirmed,
            'confirmed_at' => now(),
            'has_discrepancy' => $hasDiscrepancy,
        ])->save();

        event(new GoodsReceived(
            $locked,
            array_sum(array_column($lineValues, 'value_cents')),
            $lineValues,
            (int) $locked->estimated_charges_cents,
        ));

        return ['receipt' => $locked->refresh(), 'shortLots' => $shortLots, 'discrepancies' => $discrepancies];
    }

    /**
     * Unplanned and untracked lines with no lot rows entered get one implicit lot for their whole quantity. A
     * lot-tracked product with no lot rows is refused.
     */
    private function ensureImplicitLots(Receipt $receipt): void
    {
        $lines = $receipt->lines()->with(['product', 'lots'])->get();

        foreach ($lines as $line) {
            if ($line->outcome === ReceiptLineOutcome::SetAside || $line->lots->isNotEmpty()) {
                continue;
            }

            if ($line->product?->is_lot_tracked) {
                throw ReceivingException::lotsDoNotMatch($this->label($line), (float) $line->qty_base, 0.0);
            }

            ReceiptLineLot::query()->create([
                'receipt_line_id' => $line->getKey(),
                'lot_number' => null,
                'expires_on' => null,
                'qty_base' => $line->qty_base,
                'shelf_life_days' => null,
                'is_below_min_shelf_life' => false,
            ]);
        }
    }

    /**
     * Records the line's quantity on its order line, capped at what is still open. Anything beyond the order is in
     * stock but does not change the order; it is kept on over_receipt_base.
     */
    private function recordOnPurchaseOrder(ReceiptLine $line, PurchaseOrder $purchaseOrder, float $receivedBase): void
    {
        if ($line->purchase_order_line_id === null) {
            return;
        }

        $orderLine = $purchaseOrder->lines->firstWhere('id', $line->purchase_order_line_id);

        if ($orderLine === null) {
            return;
        }

        $open = $this->openQty($orderLine);
        $record = min($receivedBase, $open);

        if ($record > self::QUANTITY_EPSILON) {
            $this->purchaseOrders->recordReceipt($orderLine, $record);
            $orderLine->refresh();
        }
    }

    private function openAfterReceipt(ReceiptLine $line, PurchaseOrder $purchaseOrder): float
    {
        if ($line->purchase_order_line_id === null) {
            return 0.0;
        }

        $orderLine = PurchaseOrderLine::query()->find($line->purchase_order_line_id);

        return $orderLine === null ? 0.0 : $this->openQty($orderLine);
    }

    /**
     * How far a line is over the order, and over the tolerance. Unplanned lines have no order: all of it is excess.
     *
     * @return array{over: float, excess: float}
     */
    private function overReceiptFor(ReceiptLine $line, ?PurchaseOrder $purchaseOrder): array
    {
        $qty = (float) $line->qty_base;

        if ($line->purchase_order_line_id === null || $purchaseOrder === null) {
            return ['over' => $qty, 'excess' => $qty];
        }

        $orderLine = $purchaseOrder->lines->firstWhere('id', $line->purchase_order_line_id)
            ?? PurchaseOrderLine::query()->find($line->purchase_order_line_id);

        if ($orderLine === null) {
            return ['over' => $qty, 'excess' => $qty];
        }

        $ordered = max(0.0, (float) $orderLine->qty_base - (float) $orderLine->qty_cancelled_base);
        $received = (float) $orderLine->qty_received_base;
        $tolerance = (float) app(ReceivingSettings::class)->over_receipt_tolerance_percent / 100;

        $open = max(0.0, $ordered - $received);
        $allowed = max(0.0, $ordered * (1 + $tolerance) - $received);

        return [
            'over' => round(max(0.0, $qty - $open), 4),
            'excess' => round(max(0.0, $qty - $allowed), 4),
        ];
    }

    private function openQty(PurchaseOrderLine $orderLine): float
    {
        return max(0.0, round((float) $orderLine->qty_base - (float) $orderLine->qty_received_base - (float) $orderLine->qty_cancelled_base, 4));
    }

    private function lineOutcome(bool $lowShelfLife, float $damaged): ReceiptLineOutcome
    {
        return match (true) {
            $lowShelfLife => ReceiptLineOutcome::Quarantined,
            $damaged > 0 => ReceiptLineOutcome::Damaged,
            default => ReceiptLineOutcome::Accepted,
        };
    }

    /**
     * @return list<array{receipt_line_id: int, product_id: int, qty_base: float, unit_cost_cents: int, value_cents: int}>
     */
    private function lineValues(Receipt $receipt): array
    {
        return $receipt->lines()
            ->where('outcome', '!=', ReceiptLineOutcome::SetAside->value)
            ->get()
            ->map(fn (ReceiptLine $line): array => [
                'receipt_line_id' => $line->getKey(),
                'product_id' => (int) $line->product_id,
                'qty_base' => (float) $line->qty_base,
                'unit_cost_cents' => (int) $line->unit_cost_cents,
                'value_cents' => (int) round((float) $line->qty_base * (int) $line->unit_cost_cents),
            ])
            ->values()
            ->all();
    }

    /**
     * Shelf-life accepted: the lot becomes closeout, the stock moves from quarantine to receiving as available, and
     * a put-away task is created for it.
     */
    private function acceptShortShelfLife(User $decider, ReceiptLineLot $row): void
    {
        $lot = Lot::query()->findOrFail($row->lot_id);

        if ($lot->stage !== LotStage::Quarantine) {
            return;
        }

        $receipt = $row->receiptLine->receipt;
        $quarantine = $receipt->warehouse->systemLocation(LocationType::Quarantine);
        $receiving = $receipt->warehouse->systemLocation(LocationType::Receiving);

        $lot->forceFill(['stage' => LotStage::Closeout, 'stage_changed_at' => now()])->save();

        $this->moveHeldStock($decider, $lot, $quarantine, $receiving, StockStatus::Available, 'Shelf life accepted as closeout');

        $row->forceFill(['location_id' => $receiving->getKey()])->save();
        $row->receiptLine->forceFill(['outcome' => ReceiptLineOutcome::Accepted])->save();

        $this->putaway->createTasksForReceipt($receipt);
    }

    /**
     * Shelf life rejected: the stock is set aside in the returns location for the vendor return (Phase 12).
     */
    private function rejectShortShelfLife(User $decider, ReceiptLineLot $row): void
    {
        $lot = Lot::query()->findOrFail($row->lot_id);
        $receipt = $row->receiptLine->receipt;
        $quarantine = $receipt->warehouse->systemLocation(LocationType::Quarantine);
        $returns = $receipt->warehouse->systemLocation(LocationType::Returns);

        $this->moveHeldStock($decider, $lot, $quarantine, $returns, StockStatus::Returned, 'Shelf life rejected: return to vendor');

        $row->forceFill(['location_id' => $returns->getKey()])->save();
        $row->receiptLine->forceFill(['outcome' => ReceiptLineOutcome::Rejected])->save();
    }

    private function moveHeldStock(User $user, Lot $lot, Location $from, Location $to, StockStatus $toStatus, string $note): void
    {
        $balances = StockBalance::query()
            ->where('lot_id', $lot->getKey())
            ->where('location_id', $from->getKey())
            ->where('status', StockStatus::Quarantine->value)
            ->where('qty_on_hand', '>', 0)
            ->with('pallet')
            ->get();

        foreach ($balances as $balance) {
            $this->inventory->transfer($user, $lot, $from, $to, (float) $balance->qty_on_hand, [
                'status' => StockStatus::Quarantine,
                'to_status' => $toStatus,
                'pallet' => $balance->pallet,
                'to_pallet' => $balance->pallet,
                'notes' => $note,
            ]);
        }
    }

    private function orderLineFor(Receipt $receipt, Product $product): ?PurchaseOrderLine
    {
        if ($receipt->purchase_order_id === null) {
            return null;
        }

        $candidates = PurchaseOrderLine::query()
            ->where('purchase_order_id', $receipt->purchase_order_id)
            ->where('product_id', $product->getKey())
            ->with('unit')
            ->orderBy('line_no')
            ->orderBy('id')
            ->get();

        return $candidates->first(fn (PurchaseOrderLine $line): bool => $this->openQty($line) > 0) ?? $candidates->first();
    }

    /**
     * Cost per base unit of an order line. Order costs are per ordered unit (a carton), so divide by its factor.
     */
    private function baseUnitCost(PurchaseOrderLine $orderLine): int
    {
        $orderLine->loadMissing('unit');
        $factor = max(1.0, (float) $orderLine->unit->factor);

        return (int) round((int) $orderLine->unit_cost_cents / $factor);
    }

    private function latestOverReceiptRequest(ReceiptLine $line): ?ApprovalRequest
    {
        return $line->approvalRequests()
            ->where('rule_key', ApprovalRuleKey::OverReceipt->value)
            ->first();
    }

    private function minShelfLifeFor(Product $product): ?int
    {
        $days = $product->min_shelf_life_days ?? app(ReceivingSettings::class)->default_min_shelf_life_days;

        return $days === null ? null : (int) $days;
    }

    private function shelfLifeDays(CarbonInterface $expiresOn): int
    {
        return (int) now()->startOfDay()->diffInDays($expiresOn->copy()->startOfDay(), false);
    }

    private function barcodeOrFail(string $barcode): ProductBarcode
    {
        $productBarcode = ProductBarcode::query()
            ->with('unit.product')
            ->where('barcode', trim($barcode))
            ->first();

        if ($productBarcode === null || $productBarcode->unit === null) {
            throw ReceivingException::barcodeNotFound(trim($barcode));
        }

        return $productBarcode;
    }

    private function lockDraft(Receipt $receipt): Receipt
    {
        $locked = Receipt::query()->whereKey($receipt->getKey())->lockForUpdate()->firstOrFail();

        if ($locked->state !== ReceiptState::Draft) {
            throw ReceivingException::receiptNotDraft();
        }

        return $locked;
    }

    private function systemLocation(string $warehouseName, ?Location $location): Location
    {
        return $location ?? throw ReceivingException::noReceivingLocation($warehouseName);
    }

    private function label(ReceiptLine $line): string
    {
        $sku = $line->product?->sku;

        return $sku !== null ? "Line {$line->getKey()} ({$sku})" : "Line {$line->getKey()}";
    }
}
