<?php

use App\Filament\Resources\CreditRequests\Pages\ListCreditRequests;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\RelationManagers\CreditRequestsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\NotesRelationManager;
use App\Filament\Resources\DistributionAgreements\Pages\ListDistributionAgreements;
use App\Filament\Resources\PaymentTerms\Pages\ListPaymentTerms;
use App\Filament\Resources\Vendors\Pages\EditVendor;
use App\Filament\Resources\Vendors\Pages\ListVendors;
use App\Filament\Resources\Vendors\RelationManagers\AgreementsRelationManager;
use App\Filament\Resources\Vendors\RelationManagers\VendorProductsRelationManager;
use App\Models\CreditRequest;
use App\Models\Customer;
use App\Models\CustomerNote;
use App\Models\DistributionAgreement;
use App\Models\PaymentTerm;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Vendor;
use App\Models\VendorProduct;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(ownerUser());
});

it('keeps the vendor list query count flat as vendors are added', function () {
    Vendor::factory()->count(2)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListVendors::class)->assertOk(),
        fn () => Vendor::factory()->count(5)->create(),
    );
});

it('keeps the distribution agreement list query count flat', function () {
    DistributionAgreement::factory()->count(2)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListDistributionAgreements::class)->assertOk(),
        fn () => DistributionAgreement::factory()->count(5)->create(),
    );
});

it('keeps the customer list query count flat', function () {
    Customer::factory()->count(2)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListCustomers::class)->assertOk(),
        fn () => Customer::factory()->count(5)->create(),
    );
});

it('keeps the credit request list query count flat', function () {
    CreditRequest::factory()->count(2)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListCreditRequests::class)->assertOk(),
        fn () => CreditRequest::factory()->count(5)->create(),
    );
});

it('keeps the payment term list query count flat', function () {
    PaymentTerm::factory()->count(2)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListPaymentTerms::class)->assertOk(),
        fn () => PaymentTerm::factory()->count(5)->create(),
    );
});

it('keeps the vendor agreements relation manager query count flat', function () {
    $vendor = Vendor::factory()->create();
    DistributionAgreement::factory()->create(['vendor_id' => $vendor->getKey()]);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(AgreementsRelationManager::class, ['ownerRecord' => $vendor, 'pageClass' => EditVendor::class])->assertOk(),
        fn () => DistributionAgreement::factory()->count(5)->create(['vendor_id' => $vendor->getKey()]),
    );
});

it('keeps the vendor cost relation manager query count flat', function () {
    $vendor = Vendor::factory()->create();
    $product = Product::factory()->withUnits()->create();
    $unit = ProductUnit::query()->where('product_id', $product->getKey())->firstOrFail();
    VendorProduct::factory()->forUnit($unit)->create(['vendor_id' => $vendor->getKey(), 'product_id' => $product->getKey()]);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(VendorProductsRelationManager::class, ['ownerRecord' => $vendor, 'pageClass' => EditVendor::class])->assertOk(),
        fn () => VendorProduct::factory()->count(5)->forUnit($unit)->create(['vendor_id' => $vendor->getKey(), 'product_id' => $product->getKey()]),
    );
});

it('keeps the customer notes relation manager query count flat', function () {
    $customer = Customer::factory()->create();
    CustomerNote::factory()->create(['customer_id' => $customer->getKey()]);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(NotesRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])->assertOk(),
        fn () => CustomerNote::factory()->count(5)->create(['customer_id' => $customer->getKey()]),
    );
});

it('keeps the customer credit requests relation manager query count flat', function () {
    $customer = Customer::factory()->create();
    CreditRequest::factory()->create(['customer_id' => $customer->getKey()]);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(CreditRequestsRelationManager::class, ['ownerRecord' => $customer, 'pageClass' => EditCustomer::class])->assertOk(),
        fn () => CreditRequest::factory()->count(5)->create(['customer_id' => $customer->getKey()]),
    );
});
