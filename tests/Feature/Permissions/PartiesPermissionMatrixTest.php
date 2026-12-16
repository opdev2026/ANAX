<?php

use App\Models\Customer;
use App\Models\Vendor;
use App\Services\Numbering\DocumentNumberService;

it('gives each role the vendor and customer permissions of the matrix', function (string $role, string $ability, bool $allowed) {
    expect(userWithRole($role)->can($ability))->toBe($allowed);
})->with([
    'owner edits credit' => ['owner', 'edit_customer_credit', true],
    'manager cannot edit credit' => ['manager', 'edit_customer_credit', false],
    'manager sets vendor cost' => ['manager', 'set_vendor_cost', true],
    'manager approves wholesale' => ['manager', 'approve_wholesale_account_approval', true],
    'manager cannot approve credit grant' => ['manager', 'approve_credit_terms_grant', false],
    'manager sees vendor private' => ['manager', 'view_vendor_private', true],
    'seller cannot see vendor private' => ['seller', 'view_vendor_private', false],
    'seller creates credit request' => ['seller', 'create_credit_request', true],
    'seller cannot see all customers' => ['seller', 'scope_all_customers', false],
    'seller cannot approve wholesale' => ['seller', 'approve_wholesale_account_approval', false],
    'inventory sees vendor names' => ['inventory', 'view_vendor', true],
    'inventory cannot see vendor private' => ['inventory', 'view_vendor_private', false],
    'inventory cannot see vendor costs' => ['inventory', 'view_any_vendor_product', false],
    'inventory cannot see customers' => ['inventory', 'view_any_customer', false],
    'accountant sees vendor private' => ['accountant', 'view_vendor_private', true],
    'accountant holds payment terms' => ['accountant', 'manage_payment_terms', true],
    'cpa sees vendor private' => ['cpa', 'view_vendor_private', true],
    'cpa cannot hold customers' => ['cpa', 'hold_customer', false],
    'cashier sees no customers' => ['cashier', 'view_any_customer', false],
    'driver has no vendor access' => ['driver', 'view_any_vendor', false],
]);

it('lets a seller view only the customers assigned to them through the policy', function () {
    $seller = userWithRole('seller');
    $own = Customer::factory()->assignedTo($seller)->create();
    $other = Customer::factory()->assignedTo(userWithRole('seller'))->create();

    expect($seller->can('view', $own))->toBeTrue()
        ->and($seller->can('view', $other))->toBeFalse()
        ->and($seller->can('update', $other))->toBeFalse();
});

it('lets the owner pass the vendor delete policy and keeps inventory out', function () {
    $vendor = Vendor::factory()->create();

    expect(ownerUser()->can('delete', $vendor))->toBeTrue()
        ->and(userWithRole('inventory')->can('delete', $vendor))->toBeFalse();
});

it('issues customer account numbers from a sequence without a year', function () {
    $service = app(DocumentNumberService::class);

    $first = $service->nextWithoutYear('customer');
    $second = $service->nextWithoutYear('customer');

    expect($first)->toMatch('/^CUS-\d{6}$/')
        ->and($second)->not->toBe($first);
});
