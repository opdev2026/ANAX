<?php

use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\RelationManagers\DepositsRelationManager;
use App\Filament\Resources\PurchaseOrders\RelationManagers\RevisionsRelationManager;
use App\Filament\Resources\ReorderSuggestions\Pages\ListReorderSuggestions;
use App\Filament\Resources\VendorDeposits\Pages\ListVendorDeposits;
use App\Models\Product;
use App\Models\ProductStockSummary;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderRevision;
use App\Models\User;
use App\Models\VendorDeposit;
use App\Models\VendorProduct;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Purchasing\ReorderService;
use Livewire\Livewire;

require_once __DIR__.'/../Purchasing/PurchasingFixtures.php';

/*
| Phase 05 list pages, relation managers and reorder generation do not query per row.
*/

beforeEach(function (): void {
    $this->fixtures = purchasingFixtures();
    $this->owner = ownerUser();
    $this->actingAs($this->owner);
    VendorProduct::factory()->forUnit($this->fixtures['carton'])->costing(1200)->create([
        'vendor_id' => $this->fixtures['vendor']->getKey(),
        'is_preferred' => true,
    ]);
});

function addDraftOrder(array $fixtures, User $creator): PurchaseOrder
{
    return draftPurchaseOrder($fixtures, $creator, uomQty: 2);
}

function addStockedProduct(array $fixtures): void
{
    $product = Product::factory()->active()->withUnits()->create(['reorder_point_qty' => 10]);

    ProductStockSummary::factory()->create([
        'product_id' => $product->getKey(),
        'product_variant_id' => null,
        'warehouse_id' => $fixtures['warehouse']->getKey(),
        'qty_available' => 1,
        'qty_on_order' => 0,
        'qty_backordered' => 0,
    ]);
}

it('renders the purchase order list without per-row queries', function (): void {
    addDraftOrder($this->fixtures, $this->owner);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListPurchaseOrders::class),
        fn () => addDraftOrder($this->fixtures, $this->owner),
    );
});

it('renders the reorder list without per-row queries', function (): void {
    addStockedProduct($this->fixtures);
    app(ReorderService::class)->generate();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListReorderSuggestions::class),
        function (): void {
            addStockedProduct($this->fixtures);
            app(ReorderService::class)->generate();
        },
    );
});

it('renders the vendor deposit list without per-row queries', function (): void {
    VendorDeposit::factory()->create(['vendor_id' => $this->fixtures['vendor']->getKey()]);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListVendorDeposits::class),
        fn () => VendorDeposit::factory()->create(['vendor_id' => $this->fixtures['vendor']->getKey()]),
    );
});

it('renders the deposits and revisions relation managers without per-row queries', function (): void {
    $order = addDraftOrder($this->fixtures, $this->owner);
    VendorDeposit::factory()->forPurchaseOrder($order)->create();
    PurchaseOrderRevision::factory()->create(['purchase_order_id' => $order->getKey(), 'revision' => 1]);

    $mount = fn (string $relationManager) => Livewire::test($relationManager, [
        'ownerRecord' => $order->refresh(),
        'pageClass' => ViewPurchaseOrder::class,
    ]);

    expectQueryCountToStayFlat(
        fn () => $mount(DepositsRelationManager::class),
        fn () => VendorDeposit::factory()->forPurchaseOrder($order)->create(),
    );

    expectQueryCountToStayFlat(
        fn () => $mount(RevisionsRelationManager::class),
        fn () => PurchaseOrderRevision::factory()->create(['purchase_order_id' => $order->getKey(), 'revision' => fake()->unique()->numberBetween(2, 500)]),
    );
});

it('generates reorder suggestions over many products without per-product queries', function (): void {
    addStockedProduct($this->fixtures);

    expectQueryCountToStayFlat(
        fn () => app(ReorderService::class)->generate(),
        function (): void {
            for ($i = 0; $i < 15; $i++) {
                addStockedProduct($this->fixtures);
            }
        },
    );
});

it('renders the order view without per-line queries as the order gains lines', function (): void {
    $order = addDraftOrder($this->fixtures, $this->owner);

    $addLines = function () use ($order): void {
        $lines = [];

        for ($i = 0; $i < 10; $i++) {
            $product = Product::factory()->active()->withUnits()->create();
            $lines[] = purchaseLine($product, $product->units()->where('can_buy', true)->sole(), 2, 1000);
        }

        $existing = $order->refresh()->lines->map(fn ($line): array => [
            'product_id' => $line->product_id,
            'product_unit_id' => $line->product_unit_id,
            'uom_qty' => (float) $line->uom_qty,
            'unit_cost_cents' => $line->unit_cost_cents,
        ])->all();

        app(PurchaseOrderService::class)->update($this->owner, $order->refresh(), [], [...$existing, ...$lines]);
    };

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()]),
        $addLines,
    );
});
