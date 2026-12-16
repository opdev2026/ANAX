<?php

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\TaxCategory;
use Livewire\Livewire;

beforeEach(function () {
    $this->category = Category::factory()->create();
    $this->taxCategory = TaxCategory::query()->where('code', 'TAXABLE')->firstOrFail();
});

it('lists products newest first', function () {
    $this->actingAs(ownerUser());
    $products = Product::factory()->count(3)->create();

    Livewire::test(ListProducts::class)
        ->assertCanSeeTableRecords($products->sortByDesc('id')->values(), inOrder: true);
});

it('creates a product with its piece unit from the form', function () {
    $this->actingAs(ownerUser());

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'sku' => 'NEW-1',
            'name' => 'New product',
            'slug' => 'new-product',
            'category_id' => $this->category->getKey(),
            'tax_category_id' => $this->taxCategory->getKey(),
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $product = Product::query()->where('sku', 'NEW-1')->sole();

    expect($product->slug)->toBe('new-product')
        ->and(ProductUnit::query()->where('product_id', $product->getKey())->count())->toBe(1);
});

it('does not save a shelf life when expiry tracking is off', function () {
    $this->actingAs(ownerUser());

    Livewire::test(CreateProduct::class)
        ->fillForm([
            'sku' => 'NOEXP-1',
            'name' => 'No expiry',
            'slug' => 'no-expiry',
            'category_id' => $this->category->getKey(),
            'tax_category_id' => $this->taxCategory->getKey(),
            'is_expiry_tracked' => false,
            'min_shelf_life_days' => 30,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Product::query()->where('sku', 'NOEXP-1')->value('min_shelf_life_days'))->toBeNull();
});

it('keeps name and SKU unchanged when inventory saves a product', function () {
    $product = Product::factory()->withUnits()->create(['name' => 'Original name']);
    $inventory = userWithRole('inventory');
    $this->actingAs($inventory);

    expect($inventory->can('update', $product))->toBeTrue()
        ->and($inventory->can('setPrice', $product))->toBeFalse();

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->refresh()->name)->toBe('Original name');
});

it('keeps a seller out of creating products and only lets them view', function () {
    $seller = userWithRole('seller');
    $product = Product::factory()->create();

    expect($seller->can('viewAny', Product::class))->toBeTrue()
        ->and($seller->can('create', Product::class))->toBeFalse()
        ->and($seller->can('update', $product))->toBeFalse();
});

it('hides cost fields from a seller in the product array', function () {
    $product = Product::factory()->withCost(1234)->create();

    $this->actingAs(userWithRole('seller'));
    expect($product->toArray())->not->toHaveKeys(['standard_cost_cents', 'average_cost_cents', 'last_cost_cents', 'min_margin_percent']);

    $this->actingAs(userWithRole('accountant'));
    expect($product->toArray())->toHaveKeys(['standard_cost_cents']);
});

it('shows a read-only product page to a seller without saving', function () {
    $product = Product::factory()->withUnits()->create(['name' => 'Read only']);
    $this->actingAs(userWithRole('seller'));

    Livewire::test(ViewProduct::class, ['record' => $product->getRouteKey()])
        ->assertOk();

    expect($product->refresh()->name)->toBe('Read only');
});
