<?php

use App\Enums\CertificateStatus;
use App\Enums\CustomerStatus;
use App\Jobs\RefreshCertificateStatuses;
use App\Models\Customer;
use App\Models\CustomerAddress;
use App\Models\ResaleCertificate;
use App\Services\Customers\CustomerException;
use App\Services\Customers\CustomerMergeService;
use App\Services\Customers\ResaleCertificateService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->merges = app(CustomerMergeService::class);
    $this->certificates = app(ResaleCertificateService::class);
    $this->manager = userWithRole('manager');
});

it('moves a duplicate account to the one kept and deletes the duplicate', function () {
    $keeper = Customer::factory()->create();
    $duplicate = Customer::factory()->create();
    CustomerAddress::factory()->create(['customer_id' => $duplicate->getKey()]);

    $this->merges->merge($this->manager, $keeper, $duplicate);

    expect(CustomerAddress::query()->where('customer_id', $keeper->getKey())->count())->toBe(1)
        ->and(Customer::withTrashed()->whereKey($duplicate->getKey())->value('status'))->toBe(CustomerStatus::Inactive)
        ->and(Customer::query()->whereKey($duplicate->getKey())->exists())->toBeFalse();
});

it('refuses to merge a duplicate that still has a balance, or a customer into itself', function () {
    $keeper = Customer::factory()->create();
    $indebted = Customer::factory()->create(['balance_cents' => 2500]);

    expect(fn () => $this->merges->merge($this->manager, $keeper, $indebted))->toThrow(CustomerException::class)
        ->and(fn () => $this->merges->merge($this->manager, $keeper, $keeper))->toThrow(CustomerException::class);
});

it('lets only managers and owners merge customers', function () {
    $this->merges->merge(userWithRole('seller'), Customer::factory()->create(), Customer::factory()->create());
})->throws(AuthorizationException::class);

it('makes a customer tax-exempt with a valid resale permit and taxable once it expires, staying Active', function () {
    $customer = Customer::factory()->withResalePermit(30)->create();
    $this->certificates->recomputeTaxExemption($customer);

    expect($customer->refresh()->is_tax_exempt)->toBeTrue();

    ResaleCertificate::query()->where('customer_id', $customer->getKey())->update(['expires_on' => now()->subDay()->toDateString()]);
    $expired = $this->certificates->refreshStatuses();

    expect($expired)->toBe(1)
        ->and($customer->refresh())
        ->is_tax_exempt->toBeFalse()
        ->status->toBe(CustomerStatus::Active)
        ->and(ResaleCertificate::query()->where('customer_id', $customer->getKey())->value('status'))->toBe(CertificateStatus::Expired)
        ->and($customer->validResaleCertificate()->exists())->toBeFalse();
});

it('alerts managers when a resale permit expires', function () {
    $customer = Customer::factory()->withResalePermit(30)->create();
    ResaleCertificate::query()->where('customer_id', $customer->getKey())->update(['expires_on' => now()->subDay()->toDateString()]);
    $before = DB::table('notifications')->count();

    $this->certificates->refreshStatuses();

    expect(DB::table('notifications')->count())->toBeGreaterThan($before);
});

it('runs the certificate refresh from the daily job', function () {
    $customer = Customer::factory()->withResalePermit(30)->create();
    ResaleCertificate::query()->where('customer_id', $customer->getKey())->update(['expires_on' => now()->subDay()->toDateString()]);

    (new RefreshCertificateStatuses)->handle($this->certificates);

    expect($customer->refresh()->is_tax_exempt)->toBeFalse();
});

it('lets a manager verify a permit and makes the customer exempt, and refuses a seller', function () {
    $certificate = ResaleCertificate::factory()->pending()->create(['customer_id' => Customer::factory()->create()->getKey()]);

    $this->certificates->verify(userWithRole('seller'), $certificate);
})->throws(AuthorizationException::class);

it('verifies a pending permit for a manager', function () {
    $customer = Customer::factory()->create();
    $certificate = ResaleCertificate::factory()->pending()->create(['customer_id' => $customer->getKey(), 'expires_on' => now()->addYear()]);

    $this->certificates->verify($this->manager, $certificate);

    expect($certificate->refresh()->status)->toBe(CertificateStatus::Valid)
        ->and($customer->refresh()->is_tax_exempt)->toBeTrue();
});
