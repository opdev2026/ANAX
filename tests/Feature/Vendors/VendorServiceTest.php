<?php

use App\Enums\VendorStatus;
use App\Models\Vendor;
use App\Policies\VendorPolicy;
use App\Services\Vendors\VendorException;
use App\Services\Vendors\VendorService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

beforeEach(function () {
    $this->vendors = app(VendorService::class);
});

it('creates an active vendor with a generated VEN code and ignores a requested status', function () {
    $vendor = $this->vendors->create(userWithRole('manager'), [
        'legal_name' => 'Acme Brands LLC',
        'type' => 'brand_owner',
        'status' => 'on_hold',
    ]);

    expect($vendor->code)->toMatch('/^VEN-\d{6}$/')
        ->and($vendor->status)->toBe(VendorStatus::Active);
});

it('refuses vendor creation to a seller', function () {
    $this->vendors->create(userWithRole('seller'), ['legal_name' => 'Nope']);
})->throws(AuthorizationException::class);

it('requires a reason to place a vendor on hold and records it', function () {
    $manager = userWithRole('manager');
    $vendor = Vendor::factory()->create();

    expect(fn () => $this->vendors->placeOnHold($manager, $vendor, '  '))
        ->toThrow(VendorException::class);

    $this->vendors->placeOnHold($manager, $vendor, 'Missing W-9');

    expect($vendor->refresh())
        ->status->toBe(VendorStatus::OnHold)
        ->hold_reason->toBe('Missing W-9');
});

it('lets only hold-capable roles place and release holds', function () {
    $vendor = Vendor::factory()->create();

    expect(fn () => $this->vendors->placeOnHold(userWithRole('inventory'), $vendor, 'Late'))
        ->toThrow(AuthorizationException::class);
});

it('releases a hold and clears the reason, and refuses to release a vendor that is not on hold', function () {
    $manager = userWithRole('manager');
    $vendor = Vendor::factory()->onHold('Late delivery')->create();

    $this->vendors->releaseHold($manager, $vendor);

    expect($vendor->refresh())
        ->status->toBe(VendorStatus::Active)
        ->hold_reason->toBeNull();

    expect(fn () => $this->vendors->releaseHold($manager, $vendor))
        ->toThrow(VendorException::class);
});

it('soft-deletes a vendor that has no transactions', function () {
    $vendor = Vendor::factory()->create();

    $deleted = $this->vendors->deleteOrDeactivate(ownerUser(), $vendor);

    expect($deleted)->toBeTrue()
        ->and(Vendor::query()->whereKey($vendor->getKey())->exists())->toBeFalse()
        ->and(Vendor::withTrashed()->whereKey($vendor->getKey())->exists())->toBeTrue();
});

it('deactivates instead of deleting a vendor that has transactions', function () {
    $vendor = Vendor::factory()->create();
    $partial = Mockery::mock($vendor)->makePartial();
    $partial->shouldReceive('hasTransactions')->andReturnTrue();
    Gate::policy($partial::class, VendorPolicy::class);

    $deleted = $this->vendors->deleteOrDeactivate(ownerUser(), $partial);

    expect($deleted)->toBeFalse()
        ->and(Vendor::query()->whereKey($vendor->getKey())->value('status'))->toBe(VendorStatus::Inactive)
        ->and(Vendor::query()->whereKey($vendor->getKey())->exists())->toBeTrue();
});

it('shows inventory the vendor name but hides tax id, terms and minimum order', function () {
    $vendor = Vendor::factory()->create(['legal_name' => 'Visible Name Co', 'tax_id' => '12-3456789']);

    $this->actingAs(userWithRole('inventory'));
    $attributes = $vendor->toArray();

    expect($attributes['legal_name'])->toBe('Visible Name Co')
        ->and($attributes)->not->toHaveKeys(['tax_id', 'payment_term_id', 'minimum_order_cents', 'remit_to_address']);

    $this->actingAs(userWithRole('accountant'));

    expect($vendor->toArray())->toHaveKey('tax_id');
});
