<?php

use App\Enums\PriceListType;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\PriceLists\Pages\EditPriceList;
use App\Filament\Resources\PriceLists\Pages\ListPriceLists;
use App\Filament\Resources\PriceLists\RelationManagers\ItemsRelationManager;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\RelationManagers\PricesRelationManager;
use App\Filament\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Services\Pricing\PriceResolver;
use Livewire\Livewire;

/*
| Phase 02 list and relation pages, and the price resolver, do not query per row.
*/

it('renders the products list without per-row queries', function () {
    $this->actingAs(ownerUser());
    Product::factory()->withUnits()->withBrand()->count(3)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListProducts::class),
        fn () => Product::factory()->withUnits()->withBrand()->count(15)->create(),
    );
});

it('renders the categories list without per-row queries', function () {
    $this->actingAs(ownerUser());
    Category::factory()->child(Category::factory()->create())->count(3)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListCategories::class),
        fn () => Category::factory()->count(15)->create(),
    );
});

it('renders the brands list without per-row queries', function () {
    $this->actingAs(ownerUser());
    Brand::factory()->count(3)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListBrands::class),
        fn () => Brand::factory()->count(15)->create(),
    );
});

it('renders the price lists list without per-row queries', function () {
    $this->actingAs(ownerUser());
    PriceList::factory()->withParent(PriceList::factory()->retail()->create())->count(3)->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListPriceLists::class),
        fn () => PriceList::factory()->count(15)->create(),
    );
});

it('renders the price list items without per-row queries', function () {
    $this->actingAs(ownerUser());
    $list = PriceList::factory()->retail()->create();
    Product::factory()->withUnits()->count(3)->create()
        ->each(fn (Product $product) => PriceListItem::factory()->forList($list)->forUnit($product->units()->firstOrFail())->priced(500)->create());

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ItemsRelationManager::class, ['ownerRecord' => $list, 'pageClass' => EditPriceList::class]),
        function () use ($list) {
            Product::factory()->withUnits()->count(15)->create()
                ->each(fn (Product $product) => PriceListItem::factory()->forList($list)->forUnit($product->units()->firstOrFail())->priced(500)->create());
        },
    );
});

it('renders a product prices relation manager without per-row queries', function () {
    $this->actingAs(ownerUser());
    $product = Product::factory()->withUnits()->create();
    $unit = ProductUnit::query()->where('product_id', $product->getKey())->firstOrFail();
    PriceList::factory()->count(3)->create()->each(fn (PriceList $list) => PriceListItem::factory()->forList($list)->forUnit($unit)->priced(500)->create());

    expectQueryCountToStayFlat(
        fn () => Livewire::test(PricesRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class]),
        function () use ($unit) {
            PriceList::factory()->count(15)->create()->each(fn (PriceList $list) => PriceListItem::factory()->forList($list)->forUnit($unit)->priced(500)->create());
        },
    );
});

it('renders a product variants relation manager without per-row queries', function () {
    $this->actingAs(ownerUser());
    $product = Product::factory()->withUnits()->create(['has_variants' => true]);
    $unit = ProductUnit::query()->where('product_id', $product->getKey())->firstOrFail();
    $addVariants = fn (int $count) => ProductVariant::factory()->count($count)->create(['product_id' => $product->getKey()])
        ->each(fn (ProductVariant $variant) => ProductBarcode::factory()->forUnit($unit)->create(['product_variant_id' => $variant->getKey()]));
    $addVariants(1);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(VariantsRelationManager::class, ['ownerRecord' => $product, 'pageClass' => EditProduct::class]),
        fn () => $addVariants(15),
    );
});

it('resolves a price with a growing parent chain and growing quantity breaks in a flat number of queries', function () {
    $product = Product::factory()->withCost(100)->create();
    $unit = ProductUnit::factory()->piece()->create(['product_id' => $product->getKey()]);
    $resolver = app(PriceResolver::class);
    $top = PriceList::factory()->retail()->create();
    $tail = $top;

    expectQueryCountToStayFlat(
        fn () => $resolver->resolve($product, $unit, 5, null, PriceListType::Retail, now()),
        function () use (&$tail, $unit) {
            for ($depth = 0; $depth < 5; $depth++) {
                $child = PriceList::factory()->withParent($tail)->create(['type' => PriceListType::Wholesale]);
                $tail = $child;
            }

            $item = PriceListItem::factory()->forList($tail)->forUnit($unit)->priced(900)->create();
            foreach (range(1, 10) as $step) {
                $item->breaks()->create(['min_qty' => $step * 10, 'price_cents' => 900 - $step]);
            }
        },
    );
});
