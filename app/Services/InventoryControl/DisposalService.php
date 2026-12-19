<?php

namespace App\Services\InventoryControl;

use App\Enums\ApprovalRuleKey;
use App\Enums\DisposalState;
use App\Events\DisposalPosted;
use App\Models\ApprovalRequest;
use App\Models\Disposal;
use App\Models\Location;
use App\Models\Lot;
use App\Models\User;
use App\Services\Approvals\ApprovalService;
use App\Services\Inventory\InventoryService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\File\UploadedFile as SymfonyUploadedFile;

/**
 * Disposals, samples, donations and internal use. Each issues stock with its own movement type after approval, and the
 * value posts to the reason code's GL account in Phase 13.
 */
class DisposalService
{
    public function __construct(
        private InventoryService $inventory,
        private ApprovalService $approvals,
    ) {}

    /**
     * @param  array<string, mixed>  $attributes  type, warehouse_id, reason_code_id, recipient_name, recipient_details, notes
     */
    public function create(User $user, array $attributes): Disposal
    {
        Gate::forUser($user)->authorize('create_disposal');

        return Disposal::query()->create([
            'type' => $attributes['type'],
            'warehouse_id' => $attributes['warehouse_id'],
            'state' => DisposalState::Draft,
            'reason_code_id' => $attributes['reason_code_id'] ?? null,
            'recipient_name' => $attributes['recipient_name'] ?? null,
            'recipient_details' => $attributes['recipient_details'] ?? null,
            'total_value_cents' => 0,
            'requested_by' => $user->getKey(),
            'notes' => $attributes['notes'] ?? null,
            'created_by' => $user->getKey(),
        ]);
    }

    /**
     * @throws InventoryControlException
     */
    public function priceLines(Disposal $disposal): Disposal
    {
        if ($disposal->state !== DisposalState::Draft) {
            throw InventoryControlException::invalidState('disposal', $disposal->state->getLabel());
        }

        $disposal->load(['lines.lot', 'lines.product']);
        $total = 0;

        foreach ($disposal->lines as $line) {
            $unitCost = (int) ($line->lot?->unit_cost_cents ?? $line->product?->average_cost_cents ?? 0);
            $value = (int) round((float) $line->qty_base * $unitCost);

            $line->forceFill(['unit_cost_cents' => $unitCost, 'value_cents' => $value])->save();
            $total += $value;
        }

        $disposal->forceFill(['total_value_cents' => $total])->save();

        return $disposal->refresh();
    }

    /**
     * Sends the disposal to approval. Refused without lines, without a recipient for samples and donations, or without a
     * photo for a disposal or a reason that needs one.
     *
     * @throws InventoryControlException
     */
    public function submit(User $user, Disposal $disposal, ?SymfonyUploadedFile $photo = null): Disposal
    {
        Gate::forUser($user)->authorize('create_disposal');

        if ($photo !== null) {
            $disposal->addMedia($photo)->toMediaCollection('photos');
        }

        return DB::transaction(function () use ($user, $disposal): Disposal {
            $locked = Disposal::query()->whereKey($disposal->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== DisposalState::Draft) {
                throw InventoryControlException::invalidState('disposal', $locked->state->getLabel());
            }

            $locked->load(['lines', 'reasonCode']);

            if ($locked->lines->isEmpty()) {
                throw InventoryControlException::noLines('disposal');
            }

            if ($locked->type->requiresRecipient() && blank($locked->recipient_name)) {
                throw InventoryControlException::recipientRequired();
            }

            $needsPhoto = $locked->type->requiresPhoto() || (bool) $locked->reasonCode?->requires_photo;

            if ($needsPhoto && $locked->getMedia('photos')->isEmpty()) {
                throw InventoryControlException::photoRequired();
            }

            $this->priceLines($locked);
            $locked->refresh();

            $locked->forceFill(['state' => DisposalState::PendingApproval])->save();

            $this->approvals->request($locked, ApprovalRuleKey::WriteOff, $user, (int) $locked->total_value_cents, null, [
                'disposal' => $locked->number,
                'type' => $locked->type->value,
            ]);

            return $locked->refresh();
        });
    }

    /**
     * Opens a disposal with its lines in one transaction and prices them. Nothing moves until it is approved.
     *
     * @param  array<string, mixed>  $attributes  type, warehouse_id, reason_code_id, recipient_name, recipient_details, notes
     * @param  list<array{product_id: int, lot_id: int, location_id: int, qty_base: float|string}>  $lines
     *
     * @throws InventoryControlException
     */
    public function createWithLines(User $user, array $attributes, array $lines): Disposal
    {
        return DB::transaction(function () use ($user, $attributes, $lines): Disposal {
            $disposal = $this->create($user, $attributes);

            foreach ($lines as $line) {
                $this->addLine($disposal, Lot::query()->findOrFail($line['lot_id']), Location::query()->findOrFail($line['location_id']), (float) $line['qty_base']);
            }

            return $this->priceLines($disposal);
        });
    }

    /**
     * Adds a line that issues stock from one lot at one location when posted.
     *
     * @throws InventoryControlException
     */
    public function addLine(Disposal $disposal, Lot $lot, Location $location, float $qtyBase): void
    {
        if ($disposal->state !== DisposalState::Draft) {
            throw InventoryControlException::invalidState('disposal', $disposal->state->getLabel());
        }

        if ($qtyBase <= 0) {
            throw InventoryControlException::quantityNotPositive();
        }

        $disposal->lines()->create([
            'product_id' => $lot->product_id,
            'lot_id' => $lot->getKey(),
            'location_id' => $location->getKey(),
            'qty_base' => $qtyBase,
        ]);
    }

    /**
     * @throws InventoryControlException
     */
    public function approve(User $approver, Disposal $disposal): Disposal
    {
        Gate::forUser($approver)->authorize('approve_write_off');

        $this->approvals->approve($this->pendingRequest($disposal), $approver);

        return $disposal->refresh();
    }

    /**
     * @throws InventoryControlException
     */
    public function reject(User $approver, Disposal $disposal, string $reason): Disposal
    {
        Gate::forUser($approver)->authorize('approve_write_off');

        $this->approvals->reject($this->pendingRequest($disposal), $approver, $reason);

        return $disposal->refresh();
    }

    /**
     * Called by the approval listener once granted: issues every line with the disposal's movement type.
     *
     * @throws InventoryControlException
     */
    public function postApproved(User $approver, Disposal $disposal): Disposal
    {
        $event = DB::transaction(function () use ($approver, $disposal): DisposalPosted {
            $locked = Disposal::query()->whereKey($disposal->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state !== DisposalState::PendingApproval) {
                throw InventoryControlException::invalidState('disposal', $locked->state->getLabel());
            }

            $locked->load(['lines.lot', 'lines.product', 'lines.location', 'reasonCode']);
            $postings = [];

            foreach ($locked->lines as $line) {
                $this->inventory->issue($approver, $line->lot, $line->location, (float) $line->qty_base, [
                    'source' => $locked,
                    'reason' => $locked->reasonCode,
                    'notes' => $locked->type->getLabel().' '.$locked->number,
                ], $locked->type->movementType());

                $postings[] = [
                    'reason_code_id' => $locked->reason_code_id,
                    'gl_account_code' => $locked->reasonCode?->gl_account_code,
                    'value_cents' => (int) $line->value_cents,
                    'qty' => (float) $line->qty_base,
                ];
            }

            $locked->forceFill([
                'state' => DisposalState::Posted,
                'approved_by' => $approver->getKey(),
                'approved_at' => now(),
                'posted_at' => now(),
            ])->save();

            return new DisposalPosted($locked->refresh(), $postings);
        });

        event($event);

        return $event->disposal;
    }

    /**
     * @throws InventoryControlException
     */
    public function markRejected(Disposal $disposal): void
    {
        Disposal::query()
            ->whereKey($disposal->getKey())
            ->where('state', DisposalState::PendingApproval->value)
            ->update(['state' => DisposalState::Rejected->value, 'updated_at' => now()]);
    }

    /**
     * @throws InventoryControlException
     */
    private function pendingRequest(Disposal $disposal): ApprovalRequest
    {
        $request = $disposal->state === DisposalState::PendingApproval ? $disposal->pendingApproval() : null;

        if ($request === null) {
            throw InventoryControlException::invalidState('disposal', $disposal->state->getLabel());
        }

        return $request;
    }
}
