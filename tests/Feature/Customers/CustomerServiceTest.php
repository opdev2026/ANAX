<?php

use App\Enums\ApprovalStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\PaymentTerm;
use App\Policies\CustomerPolicy;
use App\Services\Approvals\ApprovalException;
use App\Services\Customers\CustomerException;
use App\Services\Customers\CustomerService;
use Database\Seeders\PriceListSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->seed(PriceListSeeder::class);
    $this->customers = app(CustomerService::class);
    $this->seller = userWithRole('seller');
    $this->manager = userWithRole('manager');
});

it('creates a retail account Active on COD with the retail price list and a CUS number', function () {
    $customer = $this->customers->create($this->seller, [
        'type' => 'retail',
        'first_name' => 'Walk',
        'last_name' => 'In',
    ])->refresh();

    expect($customer->account_number)->toMatch('/^CUS-\d{6}$/')
        ->and($customer->status)->toBe(CustomerStatus::Active)
        ->and($customer->paymentTerm->code)->toBe('COD')
        ->and($customer->priceList->type->value)->toBe('retail')
        ->and($customer->assigned_seller_id)->toBe($this->seller->getKey())
        ->and($customer->first_order_discount_used)->toBeFalse()
        ->and($customer->canPlaceOrders())->toBeTrue();
});

it('creates a wholesale account pending approval that cannot place orders yet', function () {
    $customer = $this->customers->create($this->seller, [
        'type' => CustomerType::Wholesale,
        'business_name' => 'Bay Wholesale Co',
        'email' => 'buyer@example.test',
    ]);

    expect($customer->status)->toBe(CustomerStatus::PendingApproval)
        ->and($customer->canPlaceOrders())->toBeFalse()
        ->and($customer->isAwaitingApproval())->toBeTrue()
        ->and(Customer::query()->orderable()->whereKey($customer->getKey())->exists())->toBeFalse();
});

it('keeps a seller from assigning a new customer to another seller', function () {
    $this->customers->create($this->seller, ['type' => 'retail', 'first_name' => 'X', 'assigned_seller_id' => $this->manager->getKey()]);
})->throws(CustomerException::class);

it('refuses a seller changing the credit limit or payment terms, and allows an unchanged value', function () {
    $customer = Customer::factory()->assignedTo($this->seller)->create();
    $net30 = PaymentTerm::query()->where('code', 'NET30')->firstOrFail();

    expect(fn () => $this->customers->update($this->seller, $customer, ['credit_limit_cents' => 500000]))
        ->toThrow(CustomerException::class)
        ->and(fn () => $this->customers->update($this->seller, $customer, ['payment_term_id' => $net30->getKey()]))
        ->toThrow(CustomerException::class);

    $this->customers->update($this->seller, $customer, ['credit_limit_cents' => 0, 'phone' => '555-0100']);

    expect($customer->refresh())->credit_limit_cents->toBe(0)->phone->toBe('555-0100');
});

it('lets a seller edit their own customer but not another seller customer', function () {
    $own = Customer::factory()->assignedTo($this->seller)->create();
    $other = Customer::factory()->assignedTo(userWithRole('seller'))->create();

    $this->customers->update($this->seller, $own, ['email' => 'own@example.test']);

    expect(fn () => $this->customers->update($this->seller, $other, ['email' => 'x@example.test']))
        ->toThrow(AuthorizationException::class);
});

it('scopes a seller to their own customers and gives managers all of them', function () {
    Customer::factory()->assignedTo($this->seller)->create();
    Customer::factory()->assignedTo(userWithRole('seller'))->create();

    expect(Customer::query()->visibleTo($this->seller)->count())->toBe(1)
        ->and(Customer::query()->visibleTo($this->manager)->count())->toBe(2);
});

it('approves a wholesale account through the approvals engine and activates it', function () {
    $customer = $this->customers->create($this->seller, ['type' => 'wholesale', 'business_name' => 'Bay Co']);

    $this->customers->approveWholesaleAccount($this->manager, $customer);

    expect($customer->refresh())
        ->status->toBe(CustomerStatus::Active)
        ->approved_by->toBe($this->manager->getKey())
        ->approved_at->not->toBeNull()
        ->first_order_discount_used->toBeFalse()
        ->and($customer->canPlaceOrders())->toBeTrue()
        ->and($customer->approvalRequests()->first()->status)->toBe(ApprovalStatus::Approved);
});

it('rejects a wholesale account with a reason and keeps it out of orders', function () {
    $customer = $this->customers->create($this->seller, ['type' => 'wholesale', 'business_name' => 'Bay Co']);

    expect(fn () => $this->customers->rejectWholesaleAccount($this->manager, $customer, ' '))
        ->toThrow(CustomerException::class);

    $this->customers->rejectWholesaleAccount($this->manager, $customer, 'Permit could not be verified');

    expect($customer->refresh())
        ->status->toBe(CustomerStatus::Rejected)
        ->rejection_reason->toBe('Permit could not be verified')
        ->and($customer->canPlaceOrders())->toBeFalse();
});

it('does not let the requester approve their own wholesale account', function () {
    $customer = $this->customers->create($this->manager, ['type' => 'wholesale', 'business_name' => 'Bay Co']);

    $this->customers->approveWholesaleAccount($this->manager, $customer);
})->throws(ApprovalException::class);

it('does not let a seller approve a wholesale account', function () {
    $customer = $this->customers->create($this->seller, ['type' => 'wholesale', 'business_name' => 'Bay Co']);

    $this->customers->approveWholesaleAccount(userWithRole('seller'), $customer);
})->throws(ApprovalException::class);

it('places a customer on hold with a reason and releases it', function () {
    $customer = Customer::factory()->create();

    expect(fn () => $this->customers->placeOnHold($this->manager, $customer, ''))->toThrow(CustomerException::class);

    $this->customers->placeOnHold($this->manager, $customer, 'Past-due review');

    expect($customer->refresh())->status->toBe(CustomerStatus::OnHold)->and($customer->canPlaceOrders())->toBeFalse();

    $this->customers->releaseHold($this->manager, $customer);

    expect($customer->refresh())->status->toBe(CustomerStatus::Active)->hold_reason->toBeNull();
});

it('lets a seller not place customers on hold', function () {
    $this->customers->placeOnHold($this->seller, Customer::factory()->create(), 'Late');
})->throws(AuthorizationException::class);

it('reassigns a customer only for a user who can see all customers', function () {
    $customer = Customer::factory()->assignedTo($this->seller)->create();

    expect(fn () => $this->customers->reassignSeller($this->seller, $customer, $this->manager))
        ->toThrow(CustomerException::class);

    $this->customers->reassignSeller($this->manager, $customer, $this->manager);

    expect($customer->refresh()->assigned_seller_id)->toBe($this->manager->getKey());
});

it('moves every customer of a seller when the seller is reassigned', function () {
    Customer::factory()->count(2)->assignedTo($this->seller)->create();

    expect($this->customers->reassignAllFromSeller($this->seller, $this->manager))->toBe(2)
        ->and(Customer::query()->where('assigned_seller_id', $this->manager->getKey())->count())->toBe(2);
});

it('soft-deletes a customer with no transactions', function () {
    $customer = Customer::factory()->create();

    expect($this->customers->deleteOrDeactivate(ownerUser(), $customer))->toBeTrue()
        ->and(Customer::withTrashed()->whereKey($customer->getKey())->exists())->toBeTrue()
        ->and(Customer::query()->whereKey($customer->getKey())->exists())->toBeFalse();
});

it('deactivates a customer with transactions instead of deleting it', function () {
    $customer = Customer::factory()->create();
    $partial = Mockery::mock($customer)->makePartial();
    $partial->shouldReceive('hasTransactions')->andReturnTrue();
    Gate::policy($partial::class, CustomerPolicy::class);

    expect($this->customers->deleteOrDeactivate(ownerUser(), $partial))->toBeFalse()
        ->and(Customer::query()->whereKey($customer->getKey())->value('status'))->toBe(CustomerStatus::Inactive);
});

it('gives every customer a unique account number in sequence', function () {
    $first = Customer::factory()->create();
    $second = Customer::factory()->create();

    expect($first->account_number)->not->toBe($second->account_number)
        ->and($second->account_number)->toMatch('/^CUS-\d{6}$/');
});
