<?php

use App\Enums\PurchaseOrderType;
use App\Services\Purchasing\PurchaseOrderService;

require_once __DIR__.'/PurchasingFixtures.php';

beforeEach(function (): void {
    $this->fixtures = purchasingFixtures();
    $this->owner = ownerUser();
});

it('works out the expected margin and remaining shelf life for a closeout line', function (): void {
    $order = app(PurchaseOrderService::class)->create(
        $this->owner,
        [
            'vendor_id' => $this->fixtures['vendor']->getKey(),
            'warehouse_id' => $this->fixtures['warehouse']->getKey(),
            'type' => PurchaseOrderType::Closeout->value,
        ],
        [[
            'product_id' => $this->fixtures['product']->getKey(),
            'product_unit_id' => $this->fixtures['carton']->getKey(),
            'uom_qty' => 1,
            'unit_cost_cents' => 2400,
            'expected_expires_on' => now()->addDays(30)->toDateString(),
            'planned_price_cents' => 200,
        ]],
    );

    $line = $order->lines->sole();

    // Cost per piece is 2400 / 24 = 100. Planned price 200 gives a 50% margin.
    expect((float) $line->expected_margin_percent)->toBe(50.0)
        ->and($line->remaining_shelf_life_days)->toBe(30)
        ->and($line->planned_price_cents)->toBe(200);
});
