<?php

use App\Enums\PurchaseOrderState;
use App\Models\ProductStockSummary;
use App\Models\PurchaseOrder;
use App\Models\ReorderSuggestion;
use App\Models\VendorProduct;
use Database\Seeders\PurchasingDemoSeeder;

require_once __DIR__.'/PurchasingFixtures.php';

it('builds demo orders in different states through the services', function (): void {
    $fixtures = purchasingFixtures();
    VendorProduct::factory()->forUnit($fixtures['carton'])->costing(1200)->create(['vendor_id' => $fixtures['vendor']->getKey(), 'is_preferred' => true]);
    ProductStockSummary::factory()->create([
        'product_id' => $fixtures['product']->getKey(),
        'product_variant_id' => null,
        'warehouse_id' => $fixtures['warehouse']->getKey(),
        'qty_available' => 1,
        'qty_on_order' => 0,
        'qty_backordered' => 0,
    ]);
    $fixtures['product']->forceFill(['reorder_point_qty' => 10])->save();
    userWithRole('manager');

    $this->seed(PurchasingDemoSeeder::class);

    expect(PurchaseOrder::query()->pluck('state')->map(fn ($state) => $state->value)->sort()->values()->all())
        ->toContain(PurchaseOrderState::Draft->value, PurchaseOrderState::Sent->value, PurchaseOrderState::PartlyReceived->value)
        ->and(ReorderSuggestion::query()->exists())->toBeTrue();
});
