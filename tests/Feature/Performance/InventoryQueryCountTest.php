<?php

use App\Filament\Resources\Locations\Pages\ListLocations;
use App\Filament\Resources\Lots\Pages\ListLots;
use App\Filament\Resources\Pallets\Pages\ListPallets;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\RelationManagers\LotsRelationManager;
use App\Filament\Resources\Products\RelationManagers\StockBalancesRelationManager;
use App\Filament\Resources\Products\RelationManagers\StockMovementsRelationManager;
use App\Filament\Resources\StockBalances\Pages\ListStockBalances;
use App\Filament\Resources\StockMovements\Pages\ListStockMovements;
use App\Filament\Resources\Warehouses\Pages\ListWarehouses;
use App\Models\Location;
use App\Models\Pallet;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\Inventory\AvailabilityService;
use Livewire\Livewire;

/*
| Phase 04 list pages, relation managers and availability do not query per row.
*/

beforeEach(function () {
    $this->actingAs(ownerUser());
    $this->warehouse = Warehouse::factory()->create();
    $this->bin = stockLocation($this->warehouse);
});

function receiveOneMoreLot(Product $product, Warehouse $warehouse, Location $bin): void
{
    receiveStock($product, $bin, 5);
}

it('renders the stock on hand list without per-row queries', function () {
    receiveOneMoreLot(Product::factory()->active()->create(), $this->warehouse, $this->bin);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListStockBalances::class),
        fn () => receiveOneMoreLot(Product::factory()->active()->create(), $this->warehouse, $this->bin),
    );
});

it('renders the lots list without per-row queries', function () {
    receiveOneMoreLot(Product::factory()->active()->create(), $this->warehouse, $this->bin);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListLots::class),
        fn () => receiveOneMoreLot(Product::factory()->active()->create(), $this->warehouse, $this->bin),
    );
});

it('renders the movement ledger without per-row queries', function () {
    receiveOneMoreLot(Product::factory()->active()->create(), $this->warehouse, $this->bin);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListStockMovements::class),
        fn () => receiveOneMoreLot(Product::factory()->active()->create(), $this->warehouse, $this->bin),
    );
});

it('renders the locations list without per-row queries', function () {
    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListLocations::class),
        fn () => stockLocation($this->warehouse),
    );
});

it('renders the pallets list without per-row queries', function () {
    Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->bin->getKey()]);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListPallets::class),
        fn () => Pallet::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->bin->getKey()]),
    );
});

it('renders the warehouses list without per-row queries', function () {
    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListWarehouses::class),
        fn () => Warehouse::factory()->count(3)->create(),
    );
});

it('renders the stock tabs on a product without per-row queries', function () {
    $product = Product::factory()->active()->create();
    receiveStock($product, $this->bin, 5);

    foreach ([StockBalancesRelationManager::class, LotsRelationManager::class, StockMovementsRelationManager::class] as $manager) {
        expectQueryCountToStayFlat(
            fn () => Livewire::test($manager, ['ownerRecord' => $product, 'pageClass' => EditProduct::class]),
            fn () => receiveStock($product, $this->bin, 5),
        );
    }
});

it('answers availability without per-lot queries', function () {
    $product = Product::factory()->active()->create();
    receiveStock($product, $this->bin, 5);

    expectQueryCountToStayFlat(
        fn () => app(AvailabilityService::class)->availableQuantity($product),
        fn () => receiveStock($product, $this->bin, 5),
    );
});
