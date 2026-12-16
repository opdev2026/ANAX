<?php

use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;

it('lets inventory edit barcodes but not product names or prices', function () {
    $inventory = userWithRole('inventory');
    $product = Product::factory()->withUnits()->create();
    $unit = ProductUnit::query()->where('product_id', $product->getKey())->firstOrFail();

    expect($inventory->can('update', $product))->toBeTrue()
        ->and($inventory->can('create', Product::class))->toBeFalse()
        ->and($inventory->can('delete', $product))->toBeFalse()
        ->and($inventory->can('create', ProductBarcode::class))->toBeFalse()
        ->and($inventory->can('set_price'))->toBeFalse()
        ->and($inventory->can('manage_barcodes'))->toBeTrue()
        ->and($inventory->can('view', $unit->product))->toBeTrue();
});

it('gives cost access only to roles with view_cost', function (string $role, bool $canSeeCost) {
    expect(userWithRole($role)->can('view_cost'))->toBe($canSeeCost);
})->with([
    'seller' => ['seller', false],
    'cashier' => ['cashier', false],
    'inventory' => ['inventory', false],
    'manager' => ['manager', true],
    'accountant' => ['accountant', true],
]);

it('lets managers set prices and keeps price below cost to the owner', function () {
    $manager = userWithRole('manager');

    expect($manager->can('set_price'))->toBeTrue()
        ->and($manager->can('bulk_update_price'))->toBeTrue()
        ->and($manager->can('approve_price_below_cost'))->toBeFalse();
});

it('keeps catalog reference data out of reach of sellers and cashiers', function () {
    $seller = userWithRole('seller');

    expect($seller->can('create', Category::class))->toBeFalse()
        ->and($seller->can('create', Brand::class))->toBeFalse()
        ->and($seller->can('viewAny', PriceList::class))->toBeTrue()
        ->and($seller->can('create', PriceList::class))->toBeFalse()
        ->and($seller->can('update', PriceListItem::class))->toBeFalse();
});

it('lets the owner delete a product but not a manager', function () {
    $product = Product::factory()->create();

    expect(ownerUser()->can('delete', $product))->toBeTrue()
        ->and(userWithRole('manager')->can('delete', $product))->toBeFalse();
});
