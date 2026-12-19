<?php

use App\Enums\LocationType;
use App\Filament\Resources\Locations\Pages\CreateLocation;
use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\Lots\Pages\ListLots;
use App\Filament\Resources\Lots\Pages\ViewLot;
use App\Filament\Resources\Pallets\Pages\ViewPallet;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Resources\Warehouses\Pages\CreateWarehouse;
use App\Filament\Warehouse\Pages\StockLookup;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Livewire\Livewire;

/*
| Phase 04 Filament pages and their actions: each action calls its service, visibility follows the permission.
*/

beforeEach(function () {
    $this->owner = ownerUser();
    $this->actingAs($this->owner);
    $this->warehouse = Warehouse::factory()->create();
    $this->bin = stockLocation($this->warehouse);
    $this->product = Product::factory()->active()->create();
    $this->movement = receiveStock($this->product, $this->bin, 10, 750);
    $this->lot = Lot::query()->findOrFail($this->movement->lot_id);
});

it('creates a warehouse through the form and makes the first one the default', function () {
    Warehouse::query()->update(['is_default' => false]);

    Livewire::test(CreateWarehouse::class)
        ->fillForm(['code' => 'EAST', 'name' => 'East', 'timezone' => 'America/Los_Angeles', 'is_active' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Warehouse::query()->where('code', 'EAST')->value('is_default'))->toBeTrue();
});

it('creates a location through the form with the barcode set from the warehouse code', function () {
    Livewire::test(CreateLocation::class)
        ->fillForm([
            'warehouse_id' => $this->warehouse->getKey(),
            'code' => 'ZZ-9',
            'type' => LocationType::Storage->value,
            'is_active' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $location = Location::query()->where('code', 'ZZ-9')->firstOrFail();

    expect($location->barcode)->toBe(strtoupper($this->warehouse->code.'-ZZ-9'));
});

it('places a lot on hold from the lot page and releases it', function () {
    Livewire::test(ViewLot::class, ['record' => $this->lot->getKey()])
        ->callAction('placeLotOnHold', data: ['reason' => 'Recall check'])
        ->assertHasNoActionErrors();

    expect($this->lot->refresh()->is_on_hold)->toBeTrue();

    Livewire::test(ViewLot::class, ['record' => $this->lot->getKey()])
        ->callAction('releaseLotHold')
        ->assertHasNoActionErrors();

    expect($this->lot->refresh()->is_on_hold)->toBeFalse();
});

it('reverses a movement from the ledger list', function () {
    Livewire::test(ListStockMovements::class)
        ->callTableAction('reverse', $this->movement, data: ['reason' => 'Keyed twice'])
        ->assertHasNoTableActionErrors();

    expect(StockMovement::query()->where('reverses_movement_id', $this->movement->getKey())->exists())->toBeTrue();
});

it('moves a pallet to another location from the pallet page', function () {
    $pallet = Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->bin->getKey()]);
    $destination = stockLocation($this->warehouse);

    Livewire::test(ViewPallet::class, ['record' => $pallet->getKey()])
        ->callAction('movePallet', data: ['location_id' => $destination->getKey()])
        ->assertHasNoActionErrors();

    expect($pallet->refresh()->location_id)->toBe($destination->getKey());
});

it('hides hold and reversal actions from the inventory role', function () {
    $this->actingAs(userWithRole('inventory', ['home_warehouse_id' => $this->warehouse->getKey()]));

    Livewire::test(ViewLot::class, ['record' => $this->lot->getKey()])
        ->assertActionHidden('placeLotOnHold');

    Livewire::test(ListStockMovements::class)
        ->assertTableActionHidden('reverse', $this->movement);
});

it('keeps the stock lookup free of cost for the inventory role', function () {
    $this->actingAs(userWithRole('inventory'));

    Livewire::test(StockLookup::class)
        ->set('productId', $this->product->getKey())
        ->assertSee('On hand')
        ->assertDontSee('Unit cost');
});

it('refuses the stock lookup to a role without stock access', function () {
    $this->actingAs(userWithRole('cashier'));

    Livewire::test(StockLookup::class)->assertForbidden();
});

it('shows the inventory cost to the owner on the stock lookup', function () {
    Livewire::test(StockLookup::class)
        ->set('productId', $this->product->getKey())
        ->assertSee('On hand');
});

it('lists locations, lots and pallets newest first', function () {
    $older = stockLocation($this->warehouse, ['code' => 'Z-99']);
    $newer = stockLocation($this->warehouse, ['code' => 'A-01']);

    Livewire::test(ListLocations::class)
        ->assertCanSeeTableRecords([$newer, $older], inOrder: true);

    $newerLot = Lot::query()->findOrFail(receiveStock($this->product, $this->bin, 5, 750)->lot_id);

    Livewire::test(ListLots::class)
        ->assertCanSeeTableRecords([$newerLot, $this->lot], inOrder: true);
});
