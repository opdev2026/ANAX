<?php

use App\Enums\ApprovalStatus;
use App\Enums\CreditRequestStatus;
use App\Models\Customer;
use App\Models\PaymentTerm;
use App\Services\Approvals\ApprovalException;
use App\Services\Customers\CreditRequestService;
use App\Services\Customers\CustomerException;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->credit = app(CreditRequestService::class);
    $this->seller = userWithRole('seller');
    $this->net30 = PaymentTerm::query()->where('code', 'NET30')->firstOrFail();
    $this->customer = Customer::factory()->assignedTo($this->seller)->create();
});

it('lets a seller submit a request that leaves the customer on COD until the owner decides', function () {
    $request = $this->credit->submit($this->seller, $this->customer, 500000, $this->net30, 'Steady monthly volume');

    expect($request->status)->toBe(CreditRequestStatus::Pending)
        ->and($request->pendingApproval()->status)->toBe(ApprovalStatus::Pending)
        ->and($this->customer->refresh())
        ->credit_limit_cents->toBe(0)
        ->and($this->customer->paymentTerm->code)->toBe('COD');
});

it('allows only one pending credit request per customer', function () {
    $this->credit->submit($this->seller, $this->customer, 500000, $this->net30);

    $this->credit->submit($this->seller, $this->customer, 900000, $this->net30);
})->throws(CustomerException::class);

it('refuses to let a manager grant credit', function () {
    $request = $this->credit->submit($this->seller, $this->customer, 500000, $this->net30);

    $this->credit->approve(userWithRole('manager'), $request);
})->throws(AuthorizationException::class);

it('applies an owner approval with an adjusted limit and terms to the customer', function () {
    $request = $this->credit->submit($this->seller, $this->customer, 500000, $this->net30);
    $owner = ownerUser();

    $this->credit->approve($owner, $request, 300000, $this->net30);

    expect($request->refresh())
        ->status->toBe(CreditRequestStatus::Approved)
        ->approved_limit_cents->toBe(300000)
        ->decided_by->toBe($owner->getKey())
        ->and($this->customer->refresh())
        ->credit_limit_cents->toBe(300000)
        ->paymentTerm->code->toBe('NET30');
});

it('keeps the customer unchanged when the owner rejects the request', function () {
    $request = $this->credit->submit($this->seller, $this->customer, 500000, $this->net30);

    $this->credit->reject(ownerUser(), $request, 'No trade references');

    expect($request->refresh())
        ->status->toBe(CreditRequestStatus::Rejected)
        ->decision_reason->toBe('No trade references')
        ->and($this->customer->refresh())
        ->credit_limit_cents->toBe(0)
        ->paymentTerm->code->toBe('COD');
});

it('does not let the requester decide their own request', function () {
    $ownerWhoRequested = ownerUser();
    $request = $this->credit->submit($ownerWhoRequested, $this->customer, 500000, $this->net30);

    $this->credit->approve($ownerWhoRequested, $request);
})->throws(ApprovalException::class);
