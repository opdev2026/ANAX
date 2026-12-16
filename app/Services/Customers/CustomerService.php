<?php

namespace App\Services\Customers;

use App\Enums\ApprovalRuleKey;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\PaymentTermType;
use App\Enums\PriceListType;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\PaymentTerm;
use App\Models\PriceList;
use App\Models\User;
use App\Notifications\CustomerAccountDecisionNotification;
use App\Services\Approvals\ApprovalService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Customer master data: creating accounts, editing them with the credit fields reserved for the owner, holds,
 * seller reassignment, wholesale account decisions, and delete-or-deactivate.
 */
class CustomerService
{
    /** Changed only by the owner (edit_customer_credit), through the credit request flow or directly. */
    private const array CREDIT_ATTRIBUTES = ['credit_limit_cents', 'payment_term_id'];

    /** Never mass-assigned: changed only by the workflow methods in this class and by later phases. */
    private const array SYSTEM_ATTRIBUTES = [
        'account_number',
        'status',
        'credit_status',
        'balance_cents',
        'overdue_cents',
        'is_tax_exempt',
        'first_order_discount_used',
        'hold_reason',
        'approved_by',
        'approved_at',
        'rejection_reason',
        'ar_account_id',
        'display_name',
        'created_by',
        'updated_by',
    ];

    /**
     * Creates an account. Retail and online customers are Active at once; wholesale customers wait for approval.
     * Payment terms default to COD and the price list to the Retail, Wholesale or Online list for the type.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     * @throws CustomerException
     */
    public function create(User $actor, array $attributes): Customer
    {
        Gate::forUser($actor)->authorize('create', Customer::class);
        $this->assertCreditAttributesAllowed($actor, $attributes, null);

        $type = $attributes['type'] instanceof CustomerType
            ? $attributes['type']
            : CustomerType::from((string) $attributes['type']);

        $seller = $this->resolveSeller($actor, $attributes['assigned_seller_id'] ?? null);

        return DB::transaction(function () use ($actor, $attributes, $type, $seller): Customer {
            $customer = Customer::query()->create([
                ...Arr::except($attributes, [...self::SYSTEM_ATTRIBUTES, ...self::CREDIT_ATTRIBUTES, 'assigned_seller_id', 'type', 'price_list_id']),
                'type' => $type,
                'status' => $type === CustomerType::Wholesale ? CustomerStatus::PendingApproval : CustomerStatus::Active,
                'assigned_seller_id' => $seller->getKey(),
                'payment_term_id' => $this->codPaymentTerm()->getKey(),
                'credit_limit_cents' => 0,
                'price_list_id' => $attributes['price_list_id'] ?? $this->defaultPriceListId($type),
                'source' => $attributes['source'] ?? 'counter',
            ]);

            if ($type === CustomerType::Wholesale) {
                app(ApprovalService::class)->request(
                    $customer,
                    ApprovalRuleKey::WholesaleAccountApproval,
                    $actor,
                    null,
                    null,
                    ['customer_type' => $type->value],
                );
            }

            return $customer;
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws AuthorizationException
     * @throws CustomerException
     */
    public function update(User $actor, Customer $customer, array $attributes): Customer
    {
        Gate::forUser($actor)->authorize('update', $customer);
        $this->assertCreditAttributesAllowed($actor, $attributes, $customer);

        $customer->fill(Arr::except($attributes, [...self::SYSTEM_ATTRIBUTES, 'assigned_seller_id', 'type']))->save();

        return $customer;
    }

    /**
     * @throws AuthorizationException
     * @throws CustomerException when the reason is blank
     */
    public function placeOnHold(User $actor, Customer $customer, string $reason): Customer
    {
        Gate::forUser($actor)->authorize('hold_customer');

        if (trim($reason) === '') {
            throw CustomerException::holdReasonRequired();
        }

        $customer->forceFill([
            'status' => CustomerStatus::OnHold,
            'hold_reason' => trim($reason),
        ])->save();

        return $customer;
    }

    /**
     * @throws AuthorizationException
     * @throws CustomerException when the customer is not on hold
     */
    public function releaseHold(User $actor, Customer $customer): Customer
    {
        Gate::forUser($actor)->authorize('hold_customer');

        if ($customer->status !== CustomerStatus::OnHold) {
            throw CustomerException::notOnHold();
        }

        $customer->forceFill([
            'status' => CustomerStatus::Active,
            'hold_reason' => null,
        ])->save();

        return $customer;
    }

    /**
     * Moves one customer to another seller. Only users who can see all customers may reassign.
     *
     * @throws AuthorizationException
     */
    public function reassignSeller(User $actor, Customer $customer, User $seller): Customer
    {
        Gate::forUser($actor)->authorize('update', $customer);

        if (! $actor->can('scope_all_customers')) {
            throw CustomerException::sellerNotAllowedToAssign();
        }

        $customer->forceFill(['assigned_seller_id' => $seller->getKey()])->save();

        return $customer;
    }

    /**
     * Moves every customer of a deactivated seller to another seller (ReassignUserRecords).
     *
     * @return int Number of customers moved.
     */
    public function reassignAllFromSeller(User $from, User $to): int
    {
        return Customer::query()
            ->where('assigned_seller_id', $from->getKey())
            ->update(['assigned_seller_id' => $to->getKey(), 'updated_at' => now()]);
    }

    /**
     * Approves a wholesale account through the approvals engine. The listener then activates the account.
     *
     * @throws AuthorizationException
     * @throws CustomerException
     */
    public function approveWholesaleAccount(User $approver, Customer $customer): Customer
    {
        $pending = $this->pendingWholesaleApproval($customer);

        app(ApprovalService::class)->approve($pending, $approver);

        return $customer->refresh();
    }

    /**
     * @throws AuthorizationException
     * @throws CustomerException
     */
    public function rejectWholesaleAccount(User $approver, Customer $customer, string $reason): Customer
    {
        if (trim($reason) === '') {
            throw CustomerException::rejectionReasonRequired();
        }

        $pending = $this->pendingWholesaleApproval($customer);

        app(ApprovalService::class)->reject($pending, $approver, $reason);

        return $customer->refresh();
    }

    /**
     * Applies the decision on a wholesale account. Called by ApplyWholesaleAccountDecision, inside the approval
     * transaction. The customer is told by email when an address is on file.
     */
    public function applyAccountDecision(Customer $customer, bool $approved, User $decider, ?string $reason): void
    {
        if ($customer->status !== CustomerStatus::PendingApproval) {
            return;
        }

        if ($approved) {
            $customer->forceFill([
                'status' => CustomerStatus::Active,
                'approved_by' => $decider->getKey(),
                'approved_at' => now(),
                'rejection_reason' => null,
            ])->save();
        } else {
            $customer->forceFill([
                'status' => CustomerStatus::Rejected,
                'rejection_reason' => trim((string) $reason),
            ])->save();
        }

        if (filled($customer->email)) {
            $customer->notify(new CustomerAccountDecisionNotification($approved, $approved ? null : $reason));
        }
    }

    /**
     * Soft-deletes the customer when no transaction references it. Otherwise the customer becomes Inactive and the
     * delete is refused.
     *
     * @return bool True when the customer was deleted, false when it was deactivated instead.
     *
     * @throws AuthorizationException
     */
    public function deleteOrDeactivate(User $actor, Customer $customer): bool
    {
        Gate::forUser($actor)->authorize('delete', $customer);

        return DB::transaction(function () use ($customer): bool {
            if ($customer->hasTransactions()) {
                $customer->forceFill(['status' => CustomerStatus::Inactive])->save();

                return false;
            }

            return (bool) $customer->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $attributes
     *
     * @throws CustomerException
     */
    private function assertCreditAttributesAllowed(User $actor, array $attributes, ?Customer $customer): void
    {
        if ($actor->can('edit_customer_credit')) {
            return;
        }

        foreach (self::CREDIT_ATTRIBUTES as $attribute) {
            if (! array_key_exists($attribute, $attributes)) {
                continue;
            }

            $current = $customer?->getAttribute($attribute);

            if ($customer === null || (string) $attributes[$attribute] !== (string) $current) {
                throw CustomerException::creditFieldsRequirePermission();
            }
        }
    }

    /**
     * @throws AuthorizationException
     */
    private function resolveSeller(User $actor, int|string|null $requestedSellerId): User
    {
        if ($requestedSellerId === null || (int) $requestedSellerId === $actor->getKey()) {
            return $actor;
        }

        if (! $actor->can('scope_all_customers')) {
            throw CustomerException::sellerNotAllowedToAssign();
        }

        return User::query()->findOrFail((int) $requestedSellerId);
    }

    /**
     * @throws CustomerException
     */
    private function pendingWholesaleApproval(Customer $customer): ApprovalRequest
    {
        if ($customer->status !== CustomerStatus::PendingApproval) {
            throw CustomerException::notPendingApproval();
        }

        $pending = $customer->pendingApproval();

        if ($pending === null) {
            throw CustomerException::notPendingApproval();
        }

        return $pending;
    }

    private function codPaymentTerm(): PaymentTerm
    {
        return PaymentTerm::query()->where('type', PaymentTermType::Cod->value)->orderBy('id')->firstOrFail();
    }

    private function defaultPriceListId(CustomerType $type): ?int
    {
        return PriceList::query()
            ->whereNull('customer_id')
            ->where('type', PriceListType::from($type->value)->value)
            ->orderBy('id')
            ->value('id');
    }
}
