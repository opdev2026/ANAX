<?php

use App\Enums\AgreementStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Enums\VendorStatus;
use App\Enums\VendorType;
use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\DistributionAgreements\Pages\CreateDistributionAgreement;
use App\Filament\Resources\DistributionAgreements\Pages\EditDistributionAgreement;
use App\Filament\Resources\Vendors\Pages\CreateVendor;
use App\Models\Customer;
use App\Models\DistributionAgreement;
use App\Models\Vendor;
use Livewire\Livewire;

/**
 * The create pages must save with only the required fields: the address, contact, certificate and rebate
 * repeaters are optional and start empty.
 */
it('creates a wholesale customer from the account fields alone', function (): void {
    $this->actingAs(ownerUser());

    Livewire::test(CreateCustomer::class)
        ->fillForm([
            'type' => CustomerType::Wholesale->value,
            'business_name' => 'Sunset Mini Market',
            'phone' => '3105550142',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $customer = Customer::query()->where('business_name', 'Sunset Mini Market')->sole();

    expect($customer->status)->toBe(CustomerStatus::PendingApproval)
        ->and($customer->account_number)->toStartWith('CUS-')
        ->and($customer->addresses()->count())->toBe(0)
        ->and($customer->contacts()->count())->toBe(0);
});

it('creates a vendor from the general fields alone, numbered and active', function (): void {
    $this->actingAs(ownerUser());

    Livewire::test(CreateVendor::class)
        ->fillForm([
            'legal_name' => 'Pacific Snacks Inc.',
            'type' => VendorType::cases()[0]->value,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $vendor = Vendor::query()->where('legal_name', 'Pacific Snacks Inc.')->sole();

    expect($vendor->status)->toBe(VendorStatus::Active)
        ->and($vendor->code)->toStartWith('VEN-')
        ->and($vendor->contacts()->count())->toBe(0);
});

it('numbers a new agreement and sets its status from its dates', function (string $endsOn, AgreementStatus $expected): void {
    $this->actingAs(ownerUser());
    $vendor = Vendor::factory()->create();

    Livewire::test(CreateDistributionAgreement::class)
        ->fillForm([
            'vendor_id' => $vendor->getKey(),
            'title' => 'Snack distribution',
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => $endsOn,
            'alert_days_before_end' => 60,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $agreement = DistributionAgreement::query()->where('title', 'Snack distribution')->sole();

    expect($agreement->number)->toStartWith('AGR-')
        ->and($agreement->status)->toBe($expected);
})->with([
    'ends next year' => [fn (): string => now()->addYear()->toDateString(), AgreementStatus::Active],
    'ends within the alert window' => [fn (): string => now()->addDays(20)->toDateString(), AgreementStatus::Expiring],
]);

it('recomputes an agreement status when its end date is edited', function (): void {
    $this->actingAs(ownerUser());
    $agreement = DistributionAgreement::factory()->create([
        'status' => AgreementStatus::Active,
        'starts_on' => now()->subYear()->toDateString(),
        'ends_on' => now()->addYear()->toDateString(),
        'alert_days_before_end' => 60,
    ]);

    Livewire::test(EditDistributionAgreement::class, ['record' => $agreement->getRouteKey()])
        ->fillForm(['ends_on' => now()->subDay()->toDateString()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($agreement->refresh()->status)->toBe(AgreementStatus::Expired);
});

it('leaves a terminated agreement terminated when it is edited', function (): void {
    $this->actingAs(ownerUser());
    $agreement = DistributionAgreement::factory()->create([
        'status' => AgreementStatus::Terminated,
        'starts_on' => now()->subYear()->toDateString(),
        'ends_on' => now()->addYear()->toDateString(),
    ]);

    Livewire::test(EditDistributionAgreement::class, ['record' => $agreement->getRouteKey()])
        ->fillForm(['title' => 'Renamed'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($agreement->refresh()->status)->toBe(AgreementStatus::Terminated);
});
