<?php

use App\Enums\CustomerStatus;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Vendors\Pages\ListVendors;
use App\Models\Customer;
use App\Models\Vendor;
use App\Services\Customers\CustomerService;
use Database\Seeders\PriceListSeeder;
use Livewire\Livewire;

it('shows a seller only their own customers in the list', function () {
    $seller = userWithRole('seller');
    $own = Customer::factory()->assignedTo($seller)->create(['business_name' => 'Own Store']);
    $other = Customer::factory()->assignedTo(userWithRole('seller'))->create(['business_name' => 'Other Store']);

    $this->actingAs($seller);

    Livewire::test(ListCustomers::class)
        ->assertSee($own->display_name)
        ->assertDontSee($other->display_name);
});

it('gives a seller not-found on another seller customer edit page', function () {
    $seller = userWithRole('seller');
    $other = Customer::factory()->assignedTo(userWithRole('seller'))->create();

    $this->actingAs($seller)
        ->get(route('filament.admin.resources.customers.edit', ['record' => $other]))
        ->assertNotFound();
});

it('keeps other sellers customers out of global search for a seller', function () {
    $seller = userWithRole('seller');
    $other = Customer::factory()->assignedTo(userWithRole('seller'))->create(['business_name' => 'Searchable Other']);

    $this->actingAs($seller);

    expect(CustomerResource::getGlobalSearchEloquentQuery()->whereKey($other->getKey())->exists())->toBeFalse();
});

it('does not let a seller change the credit limit through the edit form', function () {
    $seller = userWithRole('seller');
    $customer = Customer::factory()->assignedTo($seller)->create(['credit_limit_cents' => 0]);

    $this->actingAs($seller);

    Livewire::test(EditCustomer::class, ['record' => $customer->getRouteKey()])
        ->set('data.credit_limit_cents', '500000')
        ->call('save');

    expect($customer->refresh()->credit_limit_cents)->toBe(0);
});

it('shows inventory vendor names but no tax ID or private fields on the list', function () {
    Vendor::factory()->create(['legal_name' => 'Listed Vendor LLC', 'tax_id' => '99-1234567']);

    $this->actingAs(userWithRole('inventory'));

    Livewire::test(ListVendors::class)
        ->assertSee('Listed Vendor LLC')
        ->assertDontSee('99-1234567');
});

it('keeps the owner-only status of a wholesale account out of the seller list actions', function () {
    $seller = userWithRole('seller');
    $wholesale = Customer::factory()->assignedTo($seller)->create(['status' => CustomerStatus::PendingApproval]);

    $this->actingAs($seller);

    Livewire::test(ListCustomers::class)->assertSee($wholesale->display_name)->assertDontSee('Approve account');
});

it('offers approve and reject on the customer list only to someone who may decide the request', function () {
    $this->seed(PriceListSeeder::class);
    $manager = userWithRole('manager');
    $otherManager = userWithRole('manager');
    $customer = app(CustomerService::class)
        ->create($manager, ['type' => 'wholesale', 'business_name' => 'Bay Co']);

    $this->actingAs($manager);
    Livewire::test(ListCustomers::class)
        ->assertTableActionHidden('approveAccount', $customer)
        ->assertTableActionHidden('rejectAccount', $customer);

    $this->actingAs($otherManager->refresh());
    Livewire::test(ListCustomers::class)
        ->assertTableActionVisible('approveAccount', $customer)
        ->assertTableActionVisible('rejectAccount', $customer);
});
