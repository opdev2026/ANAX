<?php

use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ProductVariant;

beforeEach(function () {
    $this->product = Product::factory()->create();
    $this->piece = ProductUnit::factory()->piece()->create(['product_id' => $this->product->getKey()]);
    $this->retailPrice = fn (): ?int => Product::query()->withRetailPrice()->whereKey($this->product->getKey())->value('retail_price_cents');
});

it('shows the current approved price of the active general retail list', function () {
    PriceListItem::factory()->forList(PriceList::factory()->retail()->create())->forUnit($this->piece)->priced(1_250)->create();

    expect(($this->retailPrice)())->toBe(1_250);
});

it('ignores retail prices from inactive or deleted lists', function () {
    PriceListItem::factory()->forList(PriceList::factory()->retail()->inactive()->create())->forUnit($this->piece)->priced(111)->create();
    $deleted = PriceList::factory()->retail()->create();
    PriceListItem::factory()->forList($deleted)->forUnit($this->piece)->priced(222)->create();
    $deleted->delete();

    expect(($this->retailPrice)())->toBeNull();
});

it('ignores variant-specific rows', function () {
    $variant = ProductVariant::factory()->create(['product_id' => $this->product->getKey()]);
    PriceListItem::factory()->forList(PriceList::factory()->retail()->create())->forUnit($this->piece)->priced(333)->create(['product_variant_id' => $variant->getKey()]);

    expect(($this->retailPrice)())->toBeNull();
});
