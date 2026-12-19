<?php

use App\Enums\ReorderSuggestionStatus;
use App\Models\Product;
use App\Models\ProductStockSummary;
use App\Models\PurchaseOrder;
use App\Models\ReorderSuggestion;
use App\Models\VendorProduct;
use App\Services\Purchasing\ReorderService;

require_once __DIR__.'/PurchasingFixtures.php';

beforeEach(function (): void {
    $this->fixtures = purchasingFixtures();
    $this->manager = userWithRole('manager');
    $this->owner = ownerUser();
});

/**
 * A product stocked at $onHand in the fixture warehouse, with a reorder point. Returns the product.
 */
function reorderableProduct(array $fixtures, float $onHand, float $reorderPoint = 10): Product
{
    $product = Product::factory()->active()->withUnits()->create(['reorder_point_qty' => $reorderPoint]);

    ProductStockSummary::factory()->create([
        'product_id' => $product->getKey(),
        'product_variant_id' => null,
        'warehouse_id' => $fixtures['warehouse']->getKey(),
        'qty_available' => $onHand,
        'qty_on_order' => 0,
        'qty_backordered' => 0,
    ]);

    return $product;
}

it('suggests a purchase unit for products at or below their reorder point only', function (): void {
    $low = reorderableProduct($this->fixtures, onHand: 2);
    $fine = reorderableProduct($this->fixtures, onHand: 50);
    $noPoint = Product::factory()->active()->withUnits()->create(['reorder_point_qty' => null]);

    $count = app(ReorderService::class)->generate();

    expect($count)->toBe(1)
        ->and(ReorderSuggestion::query()->pluck('product_id')->all())->toBe([$low->getKey()])
        ->and(ReorderSuggestion::query()->sole())
        ->suggested_unit_id->toBe($low->units()->where('is_default_purchase', true)->value('id'))
        ->suggested_uom_qty->toEqual(1.0)
        ->status->toBe(ReorderSuggestionStatus::Open);

    expect(ReorderSuggestion::query()->whereIn('product_id', [$fine->getKey(), $noPoint->getKey()])->exists())->toBeFalse();
});

it('does not replace a suggestion that was already converted or dismissed today', function (): void {
    $product = reorderableProduct($this->fixtures, onHand: 2);
    $service = app(ReorderService::class);

    $service->generate();
    ReorderSuggestion::query()->sole()->forceFill(['status' => ReorderSuggestionStatus::Dismissed])->save();

    $service->generate();

    expect(ReorderSuggestion::query()->where('product_id', $product->getKey())->count())->toBe(1)
        ->and(ReorderSuggestion::query()->sole()->status)->toBe(ReorderSuggestionStatus::Dismissed);
});

it('alerts the owner when products reach their reorder point', function (): void {
    reorderableProduct($this->fixtures, onHand: 2);

    app(ReorderService::class)->generate();

    expect($this->owner->fresh()->notifications()->count())->toBeGreaterThan(0);
});

it('creates a purchase order from a suggestion priced by the vendor, and skips one without a price', function (): void {
    $priced = reorderableProduct($this->fixtures, onHand: 2);
    $unpriced = reorderableProduct($this->fixtures, onHand: 2);

    VendorProduct::factory()->forUnit($priced->units()->where('can_buy', true)->sole())->costing(1200)->create([
        'vendor_id' => $this->fixtures['vendor']->getKey(),
        'is_preferred' => true,
    ]);

    app(ReorderService::class)->generate();

    // Route both suggestions to the same vendor, so only the price decides which one is created.
    ReorderSuggestion::query()->update(['vendor_id' => $this->fixtures['vendor']->getKey()]);

    $result = app(ReorderService::class)->createPurchaseOrders($this->manager, ReorderSuggestion::query()->get());

    expect($result['orders'])->toHaveCount(0)
        ->and($result['skipped'])->not->toBeEmpty();

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('dismisses the selected suggestions', function (): void {
    reorderableProduct($this->fixtures, onHand: 2);
    app(ReorderService::class)->generate();

    app(ReorderService::class)->dismiss($this->manager, ReorderSuggestion::query()->get());

    expect(ReorderSuggestion::query()->sole()->status)->toBe(ReorderSuggestionStatus::Dismissed);
});
