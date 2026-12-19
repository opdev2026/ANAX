<?php

use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VendorContact;
use App\Models\Warehouse;
use App\Services\Purchasing\PurchaseOrderService;

/**
 * Shared fixtures for the purchasing tests: an active vendor, a warehouse, and a product with a piece unit and a
 * buyable carton of 24 pieces. The carton is the unit ordered, unless a test says otherwise.
 *
 * @return array{vendor: Vendor, warehouse: Warehouse, product: Product, carton: ProductUnit}
 */
function purchasingFixtures(array $vendorAttributes = []): array
{
    $vendor = Vendor::factory()->create($vendorAttributes);
    VendorContact::factory()->create(['vendor_id' => $vendor->getKey(), 'email' => 'orders@vendor.test', 'receives_po' => true]);
    $warehouse = Warehouse::factory()->default()->create();
    $product = Product::factory()->active()->withUnits()->create();
    $carton = $product->units()->where('can_buy', true)->sole();

    return ['vendor' => $vendor, 'warehouse' => $warehouse, 'product' => $product, 'carton' => $carton];
}

/**
 * One order line in the shape PurchaseOrderService expects. The unit cost is explicit, so no price list is needed.
 *
 * @return array<string, mixed>
 */
function purchaseLine(Product $product, ProductUnit $unit, float $uomQty = 10, int $unitCostCents = 1200): array
{
    return [
        'product_id' => $product->getKey(),
        'product_unit_id' => $unit->getKey(),
        'uom_qty' => $uomQty,
        'unit_cost_cents' => $unitCostCents,
    ];
}

/**
 * A draft order created by $creator through the service, with one line of $uomQty cartons at $unitCostCents.
 */
function draftPurchaseOrder(array $fixtures, User $creator, float $uomQty = 10, int $unitCostCents = 1200): PurchaseOrder
{
    return app(PurchaseOrderService::class)->create(
        $creator,
        [
            'vendor_id' => $fixtures['vendor']->getKey(),
            'warehouse_id' => $fixtures['warehouse']->getKey(),
            'order_date' => now()->toDateString(),
        ],
        [purchaseLine($fixtures['product'], $fixtures['carton'], $uomQty, $unitCostCents)],
    );
}
