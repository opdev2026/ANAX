<?php

namespace App\Services\Recall;

use App\Enums\RecallState;
use App\Mail\RecallNoticeMail;
use App\Models\Lot;
use App\Models\Recall;
use App\Models\RecallCustomer;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\InventoryService;
use App\Services\Trace\LotTraceService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;

/**
 * A recall: the lots, every customer who received them, holding their stock in one action, and notifying the customers.
 * Returns to customers and to the vendor need the Phase 12 documents, so those decisions are recorded in the activity log
 * for those phases to act on.
 */
class RecallService
{
    public function __construct(
        private LotTraceService $trace,
        private InventoryService $inventory,
    ) {}

    /**
     * Opens a recall on the lots and lists the customers who received them.
     *
     * @param  list<int>  $lotIds
     *
     * @throws ExpiryCloseoutException
     */
    public function open(User $user, string $reason, array $lotIds, ?Vendor $vendor = null): Recall
    {
        Gate::forUser($user)->authorize('create_recall');

        if (trim($reason) === '') {
            throw ExpiryCloseoutException::reasonRequired();
        }

        if ($lotIds === []) {
            throw ExpiryCloseoutException::noLotsOnRecall();
        }

        return DB::transaction(function () use ($user, $reason, $lotIds, $vendor): Recall {
            $recall = Recall::query()->create([
                'reason' => trim($reason),
                'vendor_id' => $vendor?->getKey(),
                'state' => RecallState::Open,
                'opened_by' => $user->getKey(),
            ]);

            $recall->lots()->attach(array_values(array_unique($lotIds)));

            $this->refreshCustomers($recall);

            return $recall->refresh();
        });
    }

    /**
     * Rebuilds the customer list of the recall from the ledger. Quantities and dates follow the ledger; notice dates are
     * kept. Idempotent: running it twice gives the same rows.
     *
     * @return int Rows written.
     */
    public function refreshCustomers(Recall $recall): int
    {
        $recall->loadMissing('lots');

        $written = 0;

        foreach ($recall->lots as $lot) {
            $grouped = collect($this->trace->customersReceived($lot))
                ->groupBy(fn (array $row): string => $row['customer_id'].'|'.$row['document_label']);

            foreach ($grouped as $rows) {
                $first = $rows->first();

                RecallCustomer::query()->updateOrCreate(
                    [
                        'recall_id' => $recall->getKey(),
                        'lot_id' => $lot->getKey(),
                        'customer_id' => $first['customer_id'],
                        'document_label' => $first['document_label'],
                    ],
                    [
                        'qty_base' => $rows->sum('qty'),
                        'shipped_at' => $first['occurred_at'],
                        'invoice_id' => $first['invoice_id'],
                    ],
                );

                $written++;
            }
        }

        return $written;
    }

    /**
     * Puts every available balance of every lot on the recall on hold, in one action. Lots with nothing to hold, or whose
     * stock sits in a frozen bin, are counted as skipped and the rest still go on hold.
     *
     * @return array{held: int, skipped: int}
     *
     * @throws ExpiryCloseoutException
     */
    public function holdLots(User $user, Recall $recall): array
    {
        Gate::forUser($user)->authorize('hold_lot');
        $this->assertOpen($recall);

        $held = 0;
        $skipped = 0;

        $recall->loadMissing('lots');
        $reason = "Recall {$recall->number}: {$recall->reason}";

        foreach ($recall->lots as $lot) {
            try {
                $count = $this->inventory->placeLotOnHold($user, Lot::query()->findOrFail($lot->getKey()), $reason);

                if ($count > 0) {
                    $held++;
                } else {
                    $skipped++;
                }
            } catch (InventoryException) {
                $skipped++;
            }
        }

        $recall->forceFill(['state' => RecallState::OnHold])->save();

        return ['held' => $held, 'skipped' => $skipped];
    }

    /**
     * Emails each customer on the recall who has an address and has not been notified yet. Sets notified_at.
     *
     * @return array{sent: int, skipped: int}
     */
    public function notifyCustomers(User $user, Recall $recall): array
    {
        Gate::forUser($user)->authorize('notify_recall_customers');
        $this->assertOpen($recall);

        $sent = 0;
        $skipped = 0;

        $pending = RecallCustomer::query()
            ->where('recall_id', $recall->getKey())
            ->whereNull('notified_at')
            ->with(['customer', 'lot'])
            ->orderBy('id')
            ->get()
            ->groupBy('customer_id');

        foreach ($pending as $rows) {
            $customer = $rows->first()->customer;

            if ($customer === null || blank($customer->email)) {
                $skipped++;

                continue;
            }

            Mail::to($customer->email)->send(new RecallNoticeMail(
                $recall,
                $customer,
                $rows->map(fn (RecallCustomer $row): ?string => $row->lot?->lot_number)->filter()->unique()->values()->all(),
            ));

            RecallCustomer::query()->whereIn('id', $rows->modelKeys())->update(['notified_at' => now(), 'updated_at' => now()]);

            $sent++;
        }

        return ['sent' => $sent, 'skipped' => $skipped];
    }

    /**
     * Records the decision to request returns from the chosen customers. Phase 12 opens the return requests.
     *
     * @param  list<int>  $customerIds
     *
     * @throws ExpiryCloseoutException
     */
    public function openReturns(User $user, Recall $recall, array $customerIds): int
    {
        Gate::forUser($user)->authorize('create_recall');
        $this->assertOpen($recall);

        $onRecall = RecallCustomer::query()
            ->where('recall_id', $recall->getKey())
            ->whereIn('customer_id', $customerIds)
            ->distinct()
            ->count('customer_id');

        if ($onRecall !== count(array_unique($customerIds))) {
            throw ExpiryCloseoutException::lotIsNotOnRecall();
        }

        activity('recall')
            ->performedOn($recall)
            ->causedBy($user)
            ->withProperties(['decision' => 'open_returns', 'customer_ids' => array_values(array_unique($customerIds))])
            ->log('Customer returns requested');

        return $onRecall;
    }

    /**
     * Records the decision to return the recalled stock to the vendor. Phase 12 drafts the vendor return.
     *
     * @throws ExpiryCloseoutException
     */
    public function returnToVendor(User $user, Recall $recall): void
    {
        Gate::forUser($user)->authorize('create_recall');
        $this->assertOpen($recall);

        if ($recall->vendor_id === null) {
            throw ExpiryCloseoutException::vendorRequired();
        }

        activity('recall')
            ->performedOn($recall)
            ->causedBy($user)
            ->withProperties(['decision' => 'return_to_vendor', 'vendor_id' => $recall->vendor_id])
            ->log('Vendor return requested');
    }

    /**
     * @throws ExpiryCloseoutException
     */
    public function close(User $user, Recall $recall): Recall
    {
        Gate::forUser($user)->authorize('close_recall');
        $this->assertOpen($recall);

        $recall->forceFill([
            'state' => RecallState::Closed,
            'closed_by' => $user->getKey(),
            'closed_at' => now(),
        ])->save();

        return $recall->refresh();
    }

    /**
     * @throws ExpiryCloseoutException
     */
    private function assertOpen(Recall $recall): void
    {
        if ($recall->state === RecallState::Closed) {
            throw ExpiryCloseoutException::recallNotOpen();
        }
    }
}
