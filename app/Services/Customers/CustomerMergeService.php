<?php

namespace App\Services\Customers;

use App\Enums\CustomerStatus;
use App\Models\CreditRequest;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\CustomerContact;
use App\Models\CustomerNote;
use App\Models\PriceList;
use App\Models\ResaleCertificate;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Duplicate clean-up: moves a duplicate account's addresses, contacts, certificates, credit requests, notes and
 * customer price lists to the account kept, then deletes the duplicate.
 *
 * Used heavily during migration. Sales, invoices and payments are not moved yet; a duplicate with transactions is
 * refused until Phases 09 and 14 add the moves.
 */
class CustomerMergeService
{
    public function __construct(private ResaleCertificateService $certificates) {}

    /**
     * @throws AuthorizationException
     * @throws CustomerException
     */
    public function merge(User $actor, Customer $keeper, Customer $duplicate): Customer
    {
        Gate::forUser($actor)->authorize('merge_customer');

        if ($keeper->getKey() === $duplicate->getKey()) {
            throw CustomerException::mergeSameCustomer();
        }

        if ((int) $duplicate->balance_cents !== 0) {
            throw CustomerException::mergeHasBalance();
        }

        if ($duplicate->hasTransactions()) {
            throw CustomerException::mergeHasTransactions();
        }

        return DB::transaction(function () use ($actor, $keeper, $duplicate): Customer {
            $duplicateId = $duplicate->getKey();
            $keeperId = $keeper->getKey();

            CustomerAddress::query()->where('customer_id', $duplicateId)->update(['customer_id' => $keeperId]);
            CustomerContact::query()->where('customer_id', $duplicateId)->update(['customer_id' => $keeperId]);
            ResaleCertificate::query()->where('customer_id', $duplicateId)->update(['customer_id' => $keeperId]);
            CreditRequest::query()->where('customer_id', $duplicateId)->update(['customer_id' => $keeperId]);
            CustomerNote::query()->where('customer_id', $duplicateId)->update(['customer_id' => $keeperId]);
            PriceList::query()->where('customer_id', $duplicateId)->update(['customer_id' => $keeperId]);

            $duplicate->forceFill([
                'status' => CustomerStatus::Inactive,
                'hold_reason' => 'Merged into '.$keeper->account_number,
            ])->save();
            $duplicate->delete();

            activity()
                ->performedOn($keeper)
                ->causedBy($actor)
                ->withProperties(['merged_from' => $duplicate->account_number])
                ->log('Merged duplicate customer');

            $this->certificates->recomputeTaxExemption($keeper);

            return $keeper->refresh();
        });
    }
}
