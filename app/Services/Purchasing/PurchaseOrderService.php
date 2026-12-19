<?php

namespace App\Services\Purchasing;

use App\Enums\AgreementStatus;
use App\Enums\ApprovalRuleKey;
use App\Enums\ApprovalStatus;
use App\Enums\ProductStatus;
use App\Enums\PurchaseOrderState;
use App\Enums\PurchaseOrderType;
use App\Events\PurchaseOrderApproved;
use App\Events\PurchaseOrderCancelled;
use App\Events\PurchaseOrderClosed;
use App\Events\PurchaseOrderSent;
use App\Events\PurchaseOrderSubmitted;
use App\Mail\PurchaseOrderMail;
use App\Models\ApprovalRequest;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderCharge;
use App\Models\PurchaseOrderLine;
use App\Models\PurchaseOrderRevision;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Agreements\AgreementService;
use App\Services\Alerts\ManagerAlertService;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalService;
use App\Services\Inventory\StockSummaryService;
use App\Settings\PurchasingSettings;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Filament\Notifications\Notification;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

/**
 * Purchase order lifecycle (spec 05 §2, §6). Every state change runs in one transaction on a locked order row, is
 * checked against PurchaseOrderState::canTransitionTo(), and keeps the on-order quantities in step.
 */
class PurchaseOrderService
{
    public function __construct(
        private VendorPriceService $prices,
        private AgreementService $agreements,
        private StockSummaryService $stock,
        private ManagerAlertService $alerts,
        private PurchaseOrderDocumentRenderer $renderer,
    ) {}

    /**
     * Creates a draft. Lines are priced from the vendor's price list when no cost is given, and each line is checked
     * against its product's agreements. Cost increases above the threshold are flagged and sent to Managers.
     *
     * @param  array<string, mixed>  $attributes  vendor_id, warehouse_id, type, order_date, expected_date, payment_term_id,
     *                                            vendor_reference, ship_via, notes, internal_notes
     * @param  list<array<string, mixed>>  $lines  product_id, product_variant_id, product_unit_id, uom_qty, unit_cost_cents, ...
     * @param  list<array<string, mixed>>  $charges  type, description, vendor_id, estimated_cents, allocation_basis
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function create(User $actor, array $attributes, array $lines, array $charges = []): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('create_purchase_order');

        $vendor = Vendor::query()->findOrFail($attributes['vendor_id']);
        $this->assertVendorAcceptsOrders($vendor);

        $orderDate = $this->orderDateFrom($attributes);
        $type = $this->typeFrom($attributes['type'] ?? PurchaseOrderType::Regular);
        $prepared = $this->prepareLines($vendor, $lines, $orderDate, $type);

        return DB::transaction(function () use ($vendor, $attributes, $orderDate, $type, $prepared, $charges): PurchaseOrder {
            $purchaseOrder = new PurchaseOrder;
            $purchaseOrder->fill($this->headerAttributes($vendor, $attributes, $orderDate, $type));
            $purchaseOrder->state = PurchaseOrderState::Draft;
            $purchaseOrder->revision = 0;
            $purchaseOrder->save();

            $this->writeLines($purchaseOrder, $prepared);
            $this->writeCharges($purchaseOrder, $charges);
            $purchaseOrder->recalculateTotals();

            $this->alertCostIncreases($purchaseOrder, $prepared);

            return $purchaseOrder->refresh();
        });
    }

    /**
     * Replaces the header, lines and charges of a draft. Lines removed from a draft are deleted, since nothing was
     * received against them.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $lines
     * @param  list<array<string, mixed>>  $charges
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function update(User $actor, PurchaseOrder $purchaseOrder, array $attributes, array $lines, array $charges = []): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('update', $purchaseOrder);

        if (! $purchaseOrder->state->isEditable()) {
            throw PurchasingException::notEditable();
        }

        $vendor = Vendor::query()->findOrFail($attributes['vendor_id'] ?? $purchaseOrder->vendor_id);
        $this->assertVendorAcceptsOrders($vendor);

        $orderDate = $this->orderDateFrom($attributes + ['order_date' => $purchaseOrder->order_date]);
        $type = $this->typeFrom($attributes['type'] ?? $purchaseOrder->type);
        $prepared = $this->prepareLines($vendor, $lines, $orderDate, $type, $purchaseOrder);

        return DB::transaction(function () use ($purchaseOrder, $vendor, $attributes, $orderDate, $type, $prepared, $charges): PurchaseOrder {
            $locked = $this->lockOrder($purchaseOrder);
            $locked->fill($this->headerAttributes($vendor, $attributes, $orderDate, $type));
            $locked->save();

            $this->writeLines($locked, $prepared);
            $this->writeCharges($locked, $charges);
            $locked->recalculateTotals();

            $this->alertCostIncreases($locked, $prepared);

            return $locked->refresh();
        });
    }

    /**
     * Draft to approval. Within the submitter's approval limit the order is approved at once; above it, an approval
     * request goes to the approvers. The submitter never approves their own order.
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function submit(User $actor, PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('submit', $purchaseOrder);

        $purchaseOrder->loadMissing(['vendor', 'lines.product', 'lines.unit']);

        if ($purchaseOrder->state !== PurchaseOrderState::Draft) {
            throw PurchasingException::invalidTransition($purchaseOrder->state->value, PurchaseOrderState::AwaitingApproval->value);
        }

        $this->assertVendorAcceptsOrders($purchaseOrder->vendor);
        $this->assertLinesStillBuyable($purchaseOrder);

        $purchaseOrder->recalculateTotals();

        $autoApprove = ! $purchaseOrder->requiresApproval($actor);

        DB::transaction(function () use ($actor, $purchaseOrder, $autoApprove): void {
            $locked = $this->lockOrder($purchaseOrder);

            if ($autoApprove) {
                $this->transition($locked, PurchaseOrderState::Approved);
                $locked->forceFill(['approved_by' => $actor->getKey(), 'approved_at' => now()])->save();

                return;
            }

            $this->transition($locked, PurchaseOrderState::AwaitingApproval);
            app(ApprovalService::class)->request(
                $locked,
                ApprovalRuleKey::PurchaseOrderOverValue,
                $actor,
                (int) $locked->total_cents,
                null,
                ['number' => $locked->number, 'vendor' => $purchaseOrder->vendor->legal_name],
            );
        });

        event(new PurchaseOrderSubmitted($purchaseOrder->refresh()));

        if ($autoApprove) {
            event(new PurchaseOrderApproved($purchaseOrder));
        }

        return $purchaseOrder->refresh();
    }

    /**
     * Approves a pending order. The approvals engine checks eligibility (never the submitter) and then calls
     * applyApprovalDecision through ApplyPurchaseOrderDecision.
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     * @throws ApprovalException
     */
    public function approve(User $actor, PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('approve_purchase_order_over_value');

        if ((int) $purchaseOrder->created_by === $actor->getKey()) {
            throw PurchasingException::creatorCannotApprove();
        }

        $pending = $this->pendingApproval($purchaseOrder);

        app(ApprovalService::class)->approve($pending, $actor);

        return $purchaseOrder->refresh();
    }

    /**
     * @throws AuthorizationException
     * @throws PurchasingException
     * @throws ApprovalException
     */
    public function reject(User $actor, PurchaseOrder $purchaseOrder, string $reason): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('approve_purchase_order_over_value');

        if (trim($reason) === '') {
            throw PurchasingException::reasonRequired();
        }

        $pending = $this->pendingApproval($purchaseOrder);

        app(ApprovalService::class)->reject($pending, $actor, $reason);

        return $purchaseOrder->refresh();
    }

    /**
     * Applies an approval decision to an order that is waiting for one. Called by ApplyPurchaseOrderDecision inside
     * the approval transaction. A rejected order returns to Draft so it can be corrected.
     */
    public function applyApprovalDecision(PurchaseOrder $purchaseOrder, ApprovalRequest $decision): void
    {
        $locked = $this->lockOrder($purchaseOrder);

        if ($locked->state !== PurchaseOrderState::AwaitingApproval) {
            return;
        }

        if ($decision->status === ApprovalStatus::Approved) {
            $this->transition($locked, PurchaseOrderState::Approved);
            $locked->forceFill([
                'approved_by' => $decision->decided_by,
                'approved_at' => $decision->decided_at ?? now(),
            ])->save();

            event(new PurchaseOrderApproved($locked));

            return;
        }

        $this->transition($locked, PurchaseOrderState::Draft);

        if ($locked->created_by !== null) {
            Notification::make()
                ->title('Purchase order returned to draft')
                ->body("{$locked->number} was rejected: ".($decision->decision_reason ?? 'no reason given').'.')
                ->danger()
                ->sendToDatabase(User::query()->findOrFail($locked->created_by));
        }
    }

    /**
     * Sends an approved order to the vendor: marks it Sent, adds its open quantity to On order, and mails the PDF
     * document (as the mail body and an attachment). Recipients default to the vendor contacts marked to receive POs.
     *
     * @param  list<string>|null  $recipients
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function send(User $actor, PurchaseOrder $purchaseOrder, ?array $recipients = null, ?string $message = null): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('send', $purchaseOrder);

        $purchaseOrder->loadMissing(['vendor.contacts', 'warehouse', 'paymentTerm', 'lines.product', 'lines.unit', 'charges.vendor']);

        $emails = $this->normalisedRecipients($recipients ?? $this->recipientsFor($purchaseOrder));

        if ($emails === []) {
            throw PurchasingException::noRecipients();
        }

        DB::transaction(function () use ($purchaseOrder, $emails): void {
            $locked = $this->lockOrder($purchaseOrder);
            $locked->loadMissing('lines.unit');
            $this->transition($locked, PurchaseOrderState::Sent);
            $locked->forceFill(['sent_at' => now(), 'sent_to' => $emails])->save();

            $this->addOnOrder($locked, $locked->lines, 1);
        });

        $purchaseOrder->refresh()->loadMissing(['vendor.contacts', 'warehouse', 'paymentTerm', 'lines.product', 'lines.unit', 'charges.vendor']);
        $html = $this->renderer->render($purchaseOrder);

        Mail::to($emails)->send(new PurchaseOrderMail($purchaseOrder, $html, $message));

        event(new PurchaseOrderSent($purchaseOrder));

        return $purchaseOrder;
    }

    /**
     * Changes a sent or approved order. The current version is kept as a snapshot and the revision number goes up.
     * A total that rises above the actor's approval limit goes back for approval; otherwise a sent order is re-sent.
     *
     * @param  array<string, mixed>  $attributes
     * @param  list<array<string, mixed>>  $lines  line ids (from the current order) plus the new quantities and costs
     * @param  list<array<string, mixed>>  $charges
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function revise(User $actor, PurchaseOrder $purchaseOrder, array $attributes, array $lines, array $charges, string $reason): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('revise', $purchaseOrder);

        if (trim($reason) === '') {
            throw PurchasingException::reasonRequired();
        }

        $purchaseOrder->loadMissing(['vendor', 'lines.unit', 'charges']);

        if (! in_array($purchaseOrder->state, [PurchaseOrderState::Approved, PurchaseOrderState::Sent], true)) {
            throw PurchasingException::invalidTransition($purchaseOrder->state->value, 'revised');
        }

        $this->assertVendorAcceptsOrders($purchaseOrder->vendor);

        $orderDate = $this->orderDateFrom($attributes + ['order_date' => $purchaseOrder->order_date]);
        $type = $this->typeFrom($attributes['type'] ?? $purchaseOrder->type);
        $prepared = $this->prepareLines($purchaseOrder->vendor, $lines, $orderDate, $type, $purchaseOrder);
        $previousTotal = (int) $purchaseOrder->total_cents;
        $wasSent = $purchaseOrder->state === PurchaseOrderState::Sent;

        DB::transaction(function () use ($actor, $purchaseOrder, $attributes, $orderDate, $type, $prepared, $charges, $reason, $wasSent, $previousTotal): void {
            $locked = $this->lockOrder($purchaseOrder);
            $locked->loadMissing(['vendor', 'lines.unit', 'charges']);

            PurchaseOrderRevision::query()->create([
                'purchase_order_id' => $locked->getKey(),
                'revision' => (int) $locked->revision,
                'snapshot' => $this->snapshot($locked),
                'reason' => trim($reason),
                'created_by' => $actor->getKey(),
            ]);

            if ($wasSent) {
                $this->addOnOrder($locked, $locked->lines, -1);
            }

            $locked->fill($this->headerAttributes($locked->vendor, $attributes, $orderDate, $type));
            $locked->revision = (int) $locked->revision + 1;
            $locked->save();

            $this->syncLines($locked, $prepared);
            $this->writeCharges($locked, $charges);
            $locked->recalculateTotals();

            $this->alertCostIncreases($locked, $prepared);

            $needsApproval = (int) $locked->total_cents > $previousTotal && $locked->requiresApproval($actor);

            if ($needsApproval) {
                $this->transition($locked, PurchaseOrderState::AwaitingApproval);
                app(ApprovalService::class)->request(
                    $locked,
                    ApprovalRuleKey::PurchaseOrderOverValue,
                    $actor,
                    (int) $locked->total_cents,
                    null,
                    ['number' => $locked->number, 'revision' => $locked->revision],
                );

                return;
            }

            if ($wasSent) {
                $this->transition($locked, PurchaseOrderState::Approved);
            }
        });

        $purchaseOrder->refresh();

        if ($purchaseOrder->state === PurchaseOrderState::Approved && $wasSent) {
            $this->send($actor, $purchaseOrder);
        }

        return $purchaseOrder->refresh();
    }

    /**
     * Closes a partly received order: what is still open is cancelled and released from On order. The order then
     * resolves to Received, or to Closed when it has also been billed.
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function shortClose(User $actor, PurchaseOrder $purchaseOrder, string $reason): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('close', $purchaseOrder);

        if (trim($reason) === '') {
            throw PurchasingException::reasonRequired();
        }

        $purchaseOrder->loadMissing('lines.unit');

        if ($purchaseOrder->state !== PurchaseOrderState::PartlyReceived) {
            throw PurchasingException::invalidTransition($purchaseOrder->state->value, PurchaseOrderState::Received->value);
        }

        DB::transaction(function () use ($purchaseOrder, $reason): void {
            $locked = $this->lockOrder($purchaseOrder);
            $locked->loadMissing('lines.unit');

            foreach ($locked->lines as $line) {
                $open = $locked->openQtyFor($line);

                if ($open <= 0) {
                    continue;
                }

                $line->forceFill(['qty_cancelled_base' => (float) $line->qty_cancelled_base + $open])->save();
                $this->stock->adjustOnOrder((int) $line->product_id, (int) $locked->warehouse_id, $line->product_variant_id, -$open);
            }

            $locked->forceFill(['closed_reason' => trim($reason)])->save();

            $this->resolveStatus($locked);
        });

        return $purchaseOrder->refresh();
    }

    /**
     * Cancels an order. Refused once any line has a receipt, so short close is the route then.
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function cancel(User $actor, PurchaseOrder $purchaseOrder, string $reason): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('cancel', $purchaseOrder);

        if (trim($reason) === '') {
            throw PurchasingException::reasonRequired();
        }

        if (! $purchaseOrder->state->canTransitionTo(PurchaseOrderState::Cancelled)) {
            throw PurchasingException::invalidTransition($purchaseOrder->state->value, PurchaseOrderState::Cancelled->value);
        }

        if ($purchaseOrder->lines()->where('qty_received_base', '>', 0)->exists()) {
            throw PurchasingException::cancelBlockedByReceipt();
        }

        $purchaseOrder->loadMissing('lines.unit');

        DB::transaction(function () use ($purchaseOrder, $reason): void {
            $locked = $this->lockOrder($purchaseOrder);
            $locked->loadMissing('lines.unit');
            $wasSent = $locked->state === PurchaseOrderState::Sent;

            if ($wasSent) {
                $this->addOnOrder($locked, $locked->lines, -1, cancelled: true);
            }

            $this->transition($locked, PurchaseOrderState::Cancelled);
            $locked->forceFill(['cancelled_at' => now(), 'cancel_reason' => trim($reason)])->save();
        });

        event(new PurchaseOrderCancelled($purchaseOrder->refresh()));

        return $purchaseOrder;
    }

    /**
     * Copies an order's header and lines into a new draft. Costs are carried over and can be changed on the draft.
     *
     * @throws AuthorizationException
     * @throws PurchasingException
     */
    public function duplicate(User $actor, PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        Gate::forUser($actor)->authorize('create_purchase_order');

        $purchaseOrder->loadMissing(['lines', 'charges']);

        return $this->create(
            $actor,
            [
                'vendor_id' => $purchaseOrder->vendor_id,
                'warehouse_id' => $purchaseOrder->warehouse_id,
                'type' => $purchaseOrder->type->value,
                'payment_term_id' => $purchaseOrder->payment_term_id,
                'vendor_reference' => null,
                'ship_via' => $purchaseOrder->ship_via,
                'notes' => $purchaseOrder->notes,
                'internal_notes' => $purchaseOrder->internal_notes,
            ],
            $purchaseOrder->lines->map(fn (PurchaseOrderLine $line): array => [
                'product_id' => $line->product_id,
                'product_variant_id' => $line->product_variant_id,
                'product_unit_id' => $line->product_unit_id,
                'uom_qty' => (float) $line->uom_qty,
                'unit_cost_cents' => $line->unit_cost_cents,
                'vendor_part_number' => $line->vendor_part_number,
                'expected_expires_on' => $line->expected_expires_on?->toDateString(),
                'condition' => $line->condition,
                'planned_price_cents' => $line->planned_price_cents,
                'notes' => $line->notes,
            ])->all(),
            $purchaseOrder->charges->map(fn ($charge): array => [
                'type' => $charge->type->value,
                'description' => $charge->description,
                'vendor_id' => $charge->vendor_id,
                'estimated_cents' => $charge->estimated_cents,
                'allocation_basis' => $charge->allocation_basis->value,
            ])->all(),
        );
    }

    /**
     * Records goods received against one line. Called by the receiving flow (Phase 06). Moves the line's quantity
     * from On order to Received and resolves the order's status.
     *
     * @throws PurchasingException
     */
    public function recordReceipt(PurchaseOrderLine $line, float $qtyBase): PurchaseOrder
    {
        $qtyBase = round($qtyBase, 4);

        if ($qtyBase <= 0) {
            throw PurchasingException::quantityNotPositive();
        }

        return DB::transaction(function () use ($line, $qtyBase): PurchaseOrder {
            $lockedLine = PurchaseOrderLine::query()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();
            $purchaseOrder = $this->lockOrder(PurchaseOrder::query()->findOrFail($lockedLine->purchase_order_id));
            $purchaseOrder->loadMissing('lines.unit');
            $lockedLine->setRelation('unit', ProductUnit::query()->findOrFail($lockedLine->product_unit_id));

            if (! $purchaseOrder->state->isOpenForReceiving()) {
                throw PurchasingException::invalidTransition($purchaseOrder->state->value, PurchaseOrderState::PartlyReceived->value);
            }

            $label = "line {$lockedLine->line_no}";
            $open = $purchaseOrder->openQtyFor($lockedLine);

            if ($qtyBase > $open + 0.00005) {
                throw PurchasingException::receiptExceedsOpenQty($label);
            }

            $costPerBase = $this->costPerBase($lockedLine);

            $lockedLine->forceFill([
                'qty_received_base' => round((float) $lockedLine->qty_received_base + $qtyBase, 4),
            ])->save();

            $purchaseOrder->forceFill([
                'received_value_cents' => (int) $purchaseOrder->received_value_cents + (int) round($qtyBase * $costPerBase),
            ])->save();

            $this->stock->adjustOnOrder((int) $lockedLine->product_id, (int) $purchaseOrder->warehouse_id, $lockedLine->product_variant_id, -$qtyBase);

            $this->resolveStatus($purchaseOrder);

            return $purchaseOrder->refresh();
        });
    }

    /**
     * Takes received quantity back off one line when a receipt is voided (Phase 06). Puts it back on order and sets
     * the order back to Sent (nothing received left) or PartlyReceived. This is the one move back along the order's
     * lifecycle, so it is written here rather than through transition(). Closed and cancelled orders are refused.
     *
     * @throws PurchasingException
     */
    public function reverseReceipt(PurchaseOrderLine $line, float $qtyBase): PurchaseOrder
    {
        $qtyBase = round($qtyBase, 4);

        if ($qtyBase <= 0) {
            throw PurchasingException::quantityNotPositive();
        }

        return DB::transaction(function () use ($line, $qtyBase): PurchaseOrder {
            $lockedLine = PurchaseOrderLine::query()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();
            $purchaseOrder = $this->lockOrder(PurchaseOrder::query()->findOrFail($lockedLine->purchase_order_id));
            $purchaseOrder->loadMissing('lines.unit');
            $lockedLine->setRelation('unit', ProductUnit::query()->findOrFail($lockedLine->product_unit_id));

            if (! in_array($purchaseOrder->state, [PurchaseOrderState::Sent, PurchaseOrderState::PartlyReceived, PurchaseOrderState::Received], true)) {
                throw PurchasingException::invalidTransition($purchaseOrder->state->value, 'receipt voided');
            }

            $label = "line {$lockedLine->line_no}";
            $received = (float) $lockedLine->qty_received_base;

            if ($qtyBase > $received + 0.00005) {
                throw PurchasingException::quantityBelowReceived($label);
            }

            $costPerBase = $this->costPerBase($lockedLine);

            $lockedLine->forceFill(['qty_received_base' => round($received - $qtyBase, 4)])->save();

            $purchaseOrder->forceFill([
                'received_value_cents' => max(0, (int) $purchaseOrder->received_value_cents - (int) round($qtyBase * $costPerBase)),
            ])->save();

            $this->stock->adjustOnOrder((int) $lockedLine->product_id, (int) $purchaseOrder->warehouse_id, $lockedLine->product_variant_id, $qtyBase);

            $anyReceived = PurchaseOrderLine::query()
                ->where('purchase_order_id', $purchaseOrder->getKey())
                ->sum('qty_received_base') > 0;

            $purchaseOrder->forceFill([
                'state' => $anyReceived ? PurchaseOrderState::PartlyReceived : PurchaseOrderState::Sent,
                'fully_received_at' => null,
            ])->save();

            return $purchaseOrder->refresh();
        });
    }

    /**
     * Records a bill against received quantity of one line (Phase 14 calls this). Closes the order once everything
     * is received and billed.
     *
     * @throws PurchasingException
     */
    public function markBilled(PurchaseOrderLine $line, float $qtyBase, int $valueCents): PurchaseOrder
    {
        $qtyBase = round($qtyBase, 4);

        if ($qtyBase <= 0) {
            throw PurchasingException::quantityNotPositive();
        }

        return DB::transaction(function () use ($line, $qtyBase, $valueCents): PurchaseOrder {
            $lockedLine = PurchaseOrderLine::query()->whereKey($line->getKey())->lockForUpdate()->firstOrFail();
            $purchaseOrder = $this->lockOrder(PurchaseOrder::query()->findOrFail($lockedLine->purchase_order_id));

            if (! in_array($purchaseOrder->state, [PurchaseOrderState::PartlyReceived, PurchaseOrderState::Received], true)) {
                throw PurchasingException::invalidTransition($purchaseOrder->state->value, 'billed');
            }

            $unbilled = round((float) $lockedLine->qty_received_base - (float) $lockedLine->qty_billed_base, 4);

            if ($qtyBase > $unbilled + 0.00005) {
                throw PurchasingException::billExceedsReceived("line {$lockedLine->line_no}");
            }

            $lockedLine->forceFill([
                'qty_billed_base' => round((float) $lockedLine->qty_billed_base + $qtyBase, 4),
            ])->save();

            $purchaseOrder->forceFill([
                'billed_value_cents' => (int) $purchaseOrder->billed_value_cents + $valueCents,
            ])->save();

            $this->resolveStatus($purchaseOrder);

            return $purchaseOrder->refresh();
        });
    }

    /**
     * Daily: one digest alert to Managers and Inventory listing open orders past their expected date.
     *
     * @return int Number of overdue orders.
     */
    public function notifyOverdue(?CarbonInterface $today = null): int
    {
        $overdue = PurchaseOrder::query()
            ->overdue($today)
            ->with('vendor:id,legal_name')
            ->orderBy('expected_date')
            ->limit(500)
            ->get(['id', 'number', 'vendor_id', 'expected_date']);

        if ($overdue->isEmpty()) {
            return 0;
        }

        $lines = $overdue->take(10)->map(fn (PurchaseOrder $order): string => "{$order->number} ({$order->vendor->legal_name}, due {$order->expected_date->toDateString()})");

        $this->alerts->notifyRoles(
            ['manager', 'inventory'],
            'Purchase orders overdue',
            $overdue->count().' open purchase order(s) are past their expected date: '.$lines->implode('; ').'.',
        );

        return $overdue->count();
    }

    /**
     * Email addresses of the vendor contacts marked to receive purchase orders.
     *
     * @return list<string>
     */
    public function recipientsFor(PurchaseOrder $purchaseOrder): array
    {
        return $purchaseOrder->vendor->contacts
            ->filter(fn ($contact): bool => $contact->receives_po && filled($contact->email))
            ->pluck('email')
            ->values()
            ->all();
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     *
     * @throws PurchasingException
     */
    private function prepareLines(Vendor $vendor, array $lines, CarbonInterface $orderDate, PurchaseOrderType $type, ?PurchaseOrder $existing = null): array
    {
        if ($lines === []) {
            throw PurchasingException::noLines();
        }

        $existingLines = $existing === null ? collect() : $existing->loadMissing('lines')->lines->keyBy('id');
        $productIds = collect($lines)->pluck('product_id')->filter()->unique()->values();
        $products = Product::query()->with('units')->whereKey($productIds)->get()->keyBy('id');

        $prepared = [];

        foreach (array_values($lines) as $index => $input) {
            $product = $products->get((int) ($input['product_id'] ?? 0));

            if ($product === null) {
                throw PurchasingException::productNotBuyable('a line');
            }

            $unit = $product->units->firstWhere('id', (int) ($input['product_unit_id'] ?? 0));

            if ($unit === null || ! $unit->can_buy) {
                throw PurchasingException::unitNotBuyable($product->name ?? $product->sku ?? 'a product');
            }

            if ($product->status !== ProductStatus::Active) {
                throw PurchasingException::productNotBuyable($product->name ?? $product->sku ?? 'a product');
            }

            if ($this->agreements->agreementStatusFor($product) === AgreementStatus::Expired) {
                throw PurchasingException::agreementExpired($product->name ?? $product->sku ?? 'a product');
            }

            $uomQty = round((float) ($input['uom_qty'] ?? 0), 4);

            if ($uomQty <= 0) {
                throw PurchasingException::quantityNotPositive();
            }

            $factor = (float) $unit->factor;
            $qtyBase = round($uomQty * $factor, 4);

            $unitCost = isset($input['unit_cost_cents']) && $input['unit_cost_cents'] !== ''
                ? (int) $input['unit_cost_cents']
                : $this->prices->unitCostFor($vendor, $product, $unit, $uomQty, $orderDate);

            if ($unitCost === null) {
                throw PurchasingException::missingUnitCost($product->name ?? $product->sku ?? 'a product');
            }

            $costPerBase = $factor > 0 ? $unitCost / $factor : null;
            $lastCost = $product->last_cost_cents !== null ? (int) $product->last_cost_cents : null;
            $increase = ($lastCost !== null && $lastCost > 0 && $costPerBase !== null)
                ? round(($costPerBase - $lastCost) / $lastCost * 100, 4)
                : null;

            $closeout = $type->carriesLotDetails();
            $expiresOn = $closeout && filled($input['expected_expires_on'] ?? null)
                ? $this->toDate($input['expected_expires_on'])->startOfDay()
                : null;
            $plannedPrice = $closeout && isset($input['planned_price_cents']) && $input['planned_price_cents'] !== ''
                ? (int) $input['planned_price_cents']
                : null;

            $prepared[] = [
                'id' => $existingLines->has((int) ($input['id'] ?? 0)) ? (int) $input['id'] : null,
                'line_no' => $index + 1,
                'product_id' => $product->getKey(),
                'product_variant_id' => $input['product_variant_id'] ?? null,
                'product_unit_id' => $unit->getKey(),
                'vendor_part_number' => $input['vendor_part_number'] ?? null,
                'uom_qty' => $uomQty,
                'qty_base' => $qtyBase,
                'unit_cost_cents' => $unitCost,
                'line_total_cents' => (int) round($uomQty * $unitCost),
                'last_cost_cents' => $lastCost,
                'cost_increase_percent' => $increase,
                'expected_expires_on' => $expiresOn,
                'condition' => $closeout ? ($input['condition'] ?? null) : null,
                'planned_price_cents' => $plannedPrice,
                'expected_margin_percent' => ($plannedPrice !== null && $plannedPrice > 0 && $costPerBase !== null)
                    ? round(($plannedPrice - $costPerBase) / $plannedPrice * 100, 4)
                    : null,
                'remaining_shelf_life_days' => $expiresOn !== null
                    ? (int) now()->startOfDay()->diffInDays($expiresOn, false)
                    : null,
                'notes' => $input['notes'] ?? null,
                'flagged' => $increase !== null && $increase > $this->costIncreaseThreshold(),
                'max_increase' => $increase,
            ];
        }

        return $prepared;
    }

    /**
     * @param  list<array<string, mixed>>  $prepared
     */
    private function writeLines(PurchaseOrder $purchaseOrder, array $prepared): void
    {
        PurchaseOrderLine::query()->where('purchase_order_id', $purchaseOrder->getKey())->forceDelete();

        $purchaseOrder->lines()->createMany(array_map(fn (array $line): array => $this->lineAttributes($line), $prepared));
    }

    /**
     * Revision edit: lines keep their received, billed and cancelled quantities. Lines left out are removed only when
     * nothing was received or billed on them.
     *
     * @param  list<array<string, mixed>>  $prepared
     *
     * @throws PurchasingException
     */
    private function syncLines(PurchaseOrder $purchaseOrder, array $prepared): void
    {
        $existing = $purchaseOrder->lines()->get()->keyBy('id');
        $keptIds = collect($prepared)->pluck('id')->filter()->all();

        foreach ($existing as $line) {
            if (in_array($line->getKey(), $keptIds, true)) {
                continue;
            }

            if ((float) $line->qty_received_base > 0 || (float) $line->qty_billed_base > 0) {
                throw PurchasingException::lineHasReceipts("line {$line->line_no}");
            }

            // Its open quantity was already released from On order by revise(), before the lines were synced.
            $line->forceDelete();
        }

        foreach ($prepared as $input) {
            $attributes = $this->lineAttributes($input);

            if ($input['id'] === null) {
                $purchaseOrder->lines()->create($attributes);

                continue;
            }

            $line = $existing->get($input['id']);
            $floor = (float) $line->qty_received_base + (float) $line->qty_cancelled_base;

            if ((float) $input['qty_base'] + 0.00005 < $floor) {
                throw PurchasingException::quantityBelowReceived("line {$line->line_no}");
            }

            unset($attributes['qty_received_base'], $attributes['qty_billed_base'], $attributes['qty_cancelled_base']);
            $line->forceFill($attributes)->save();
        }
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private function lineAttributes(array $line): array
    {
        return collect($line)->except(['id', 'flagged', 'max_increase'])->all();
    }

    /**
     * @param  list<array<string, mixed>>  $charges
     */
    private function writeCharges(PurchaseOrder $purchaseOrder, array $charges): void
    {
        PurchaseOrderCharge::query()->where('purchase_order_id', $purchaseOrder->getKey())->forceDelete();

        $rows = collect($charges)
            ->filter(fn (array $charge): bool => (int) ($charge['estimated_cents'] ?? 0) !== 0)
            ->map(fn (array $charge): array => [
                'type' => $charge['type'],
                'description' => $charge['description'] ?? null,
                'vendor_id' => $charge['vendor_id'] ?? null,
                'estimated_cents' => (int) $charge['estimated_cents'],
                'allocation_basis' => $charge['allocation_basis'] ?? 'value',
            ])
            ->all();

        if ($rows !== []) {
            $purchaseOrder->charges()->createMany($rows);
        }
    }

    /**
     * Adds (sign 1) or releases (sign -1) the open quantity of each line on the stock summaries.
     *
     * @param  Collection<int, PurchaseOrderLine>  $lines
     */
    private function addOnOrder(PurchaseOrder $purchaseOrder, Collection $lines, int $sign, bool $cancelled = false): void
    {
        foreach ($lines as $line) {
            $open = $purchaseOrder->openQtyFor($line);

            if ($open <= 0) {
                continue;
            }

            if ($cancelled) {
                $line->forceFill(['qty_cancelled_base' => (float) $line->qty_cancelled_base + $open])->save();
            }

            $this->stock->adjustOnOrder((int) $line->product_id, (int) $purchaseOrder->warehouse_id, $line->product_variant_id, $sign * $open);
        }
    }

    /**
     * Moves the order to the next state after checking the transition map.
     *
     * @throws PurchasingException
     */
    private function transition(PurchaseOrder $purchaseOrder, PurchaseOrderState $next): void
    {
        if (! $purchaseOrder->state->canTransitionTo($next)) {
            throw PurchasingException::invalidTransition($purchaseOrder->state->value, $next->value);
        }

        $purchaseOrder->forceFill(['state' => $next])->save();
    }

    /**
     * Brings the order's status in line with its receipts and bills. Forward only: Sent to Partly received, then
     * Received, then Closed (Sent goes through Received to reach Closed).
     */
    private function resolveStatus(PurchaseOrder $purchaseOrder): void
    {
        $purchaseOrder->loadMissing('lines');

        $current = $purchaseOrder->state;
        $anyReceived = (float) $purchaseOrder->lines()->sum('qty_received_base') > 0;
        $fullyReceived = $purchaseOrder->isFullyReceived();
        $fullyBilled = $purchaseOrder->isFullyBilled();

        $target = match (true) {
            $fullyReceived && $fullyBilled => PurchaseOrderState::Closed,
            $fullyReceived => PurchaseOrderState::Received,
            $anyReceived => PurchaseOrderState::PartlyReceived,
            default => $current,
        };

        if ($fullyReceived && $purchaseOrder->fully_received_at === null) {
            $purchaseOrder->forceFill(['fully_received_at' => now()])->save();
        }

        if ($target === $current) {
            return;
        }

        $path = $target === PurchaseOrderState::Closed && $current === PurchaseOrderState::Sent
            ? [PurchaseOrderState::Received, PurchaseOrderState::Closed]
            : [$target];

        foreach ($path as $step) {
            $this->transition($purchaseOrder, $step);
        }

        if ($target === PurchaseOrderState::Closed) {
            $purchaseOrder->forceFill(['closed_at' => now()])->save();
            event(new PurchaseOrderClosed($purchaseOrder));
        }
    }

    /**
     * @throws PurchasingException
     */
    private function assertVendorAcceptsOrders(Vendor $vendor): void
    {
        if (! $vendor->status->acceptsNewOrders()) {
            throw PurchasingException::vendorNotAcceptingOrders($vendor->legal_name);
        }
    }

    /**
     * Re-checks the agreements of every line before the order is submitted.
     *
     * @throws PurchasingException
     */
    private function assertLinesStillBuyable(PurchaseOrder $purchaseOrder): void
    {
        foreach ($purchaseOrder->lines as $line) {
            $product = $line->product ?? Product::query()->findOrFail($line->product_id);

            if ($this->agreements->agreementStatusFor($product) === AgreementStatus::Expired) {
                throw PurchasingException::agreementExpired($product->name ?? $product->sku ?? 'a product');
            }
        }
    }

    private function lockOrder(PurchaseOrder $purchaseOrder): PurchaseOrder
    {
        return PurchaseOrder::query()->whereKey($purchaseOrder->getKey())->lockForUpdate()->firstOrFail();
    }

    /**
     * @throws PurchasingException
     */
    private function pendingApproval(PurchaseOrder $purchaseOrder): ApprovalRequest
    {
        $pending = $purchaseOrder->state === PurchaseOrderState::AwaitingApproval
            ? $purchaseOrder->pendingApproval()
            : null;

        if ($pending === null) {
            throw PurchasingException::notAwaitingApproval();
        }

        return $pending;
    }

    /**
     * @param  list<array<string, mixed>>  $prepared
     */
    private function alertCostIncreases(PurchaseOrder $purchaseOrder, array $prepared): void
    {
        $flagged = collect($prepared)->where('flagged', true);

        if ($flagged->isEmpty()) {
            return;
        }

        $this->alerts->notifyManagersAndOwners(
            'Vendor cost increase',
            "{$purchaseOrder->number}: {$flagged->count()} line(s) cost more than the last purchase, up to "
            .number_format((float) $flagged->max('max_increase'), 1).'%.',
        );
    }

    /**
     * Accepts the enum or its value, since forms hand back the enum and requests send the value.
     */
    private function typeFrom(PurchaseOrderType|string $type): PurchaseOrderType
    {
        return $type instanceof PurchaseOrderType ? $type : PurchaseOrderType::from($type);
    }

    /**
     * @return array<string, mixed>
     */
    private function headerAttributes(Vendor $vendor, array $attributes, CarbonInterface $orderDate, PurchaseOrderType $type): array
    {
        $expected = filled($attributes['expected_date'] ?? null)
            ? $this->toDate($attributes['expected_date'])->toDateString()
            : $orderDate->copy()->addDays((int) $vendor->lead_time_days)->toDateString();

        return [
            'vendor_id' => $vendor->getKey(),
            'warehouse_id' => $attributes['warehouse_id'] ?? $vendor->default_warehouse_id,
            'type' => $type,
            'order_date' => $orderDate->toDateString(),
            'expected_date' => $expected,
            'payment_term_id' => $attributes['payment_term_id'] ?? $vendor->payment_term_id,
            'vendor_reference' => $attributes['vendor_reference'] ?? null,
            'ship_via' => $attributes['ship_via'] ?? null,
            'notes' => $attributes['notes'] ?? null,
            'internal_notes' => $attributes['internal_notes'] ?? null,
        ];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function orderDateFrom(array $attributes): CarbonImmutable
    {
        return filled($attributes['order_date'] ?? null)
            ? $this->toDate($attributes['order_date'])->startOfDay()
            : CarbonImmutable::now()->startOfDay();
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(PurchaseOrder $purchaseOrder): array
    {
        return [
            'header' => $purchaseOrder->only([
                'number', 'vendor_id', 'warehouse_id', 'type', 'state', 'order_date', 'expected_date', 'payment_term_id',
                'vendor_reference', 'ship_via', 'notes', 'subtotal_cents', 'charges_cents', 'total_cents',
            ]),
            'lines' => $purchaseOrder->lines->map(fn (PurchaseOrderLine $line): array => $line->only([
                'id', 'line_no', 'product_id', 'product_variant_id', 'product_unit_id', 'uom_qty', 'qty_base',
                'unit_cost_cents', 'line_total_cents',
            ]))->values()->all(),
            'charges' => $purchaseOrder->charges->map(fn ($charge): array => $charge->only([
                'type', 'description', 'vendor_id', 'estimated_cents', 'allocation_basis',
            ]))->values()->all(),
        ];
    }

    /**
     * @param  list<string>  $emails
     * @return list<string>
     *
     * @throws PurchasingException
     */
    private function normalisedRecipients(array $emails): array
    {
        return collect($emails)
            ->map(fn (mixed $email): string => strtolower(trim((string) $email)))
            ->filter(fn (string $email): bool => filter_var($email, FILTER_VALIDATE_EMAIL) !== false)
            ->unique()
            ->values()
            ->all();
    }

    private function toDate(mixed $value): CarbonImmutable
    {
        return $value instanceof CarbonInterface ? CarbonImmutable::instance($value) : CarbonImmutable::parse((string) $value);
    }

    private function costPerBase(PurchaseOrderLine $line): float
    {
        $factor = (float) $line->unit->factor;

        return $factor > 0 ? (float) $line->unit_cost_cents / $factor : 0.0;
    }

    private function costIncreaseThreshold(): float
    {
        return (float) app(PurchasingSettings::class)->cost_increase_alert_percent;
    }
}
