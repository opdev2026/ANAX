<?php

use App\Jobs\FlagOverduePurchaseOrders;
use App\Jobs\GenerateReorderSuggestions;
use App\Models\PurchaseOrder;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Purchasing\ReorderService;

require_once __DIR__.'/PurchasingFixtures.php';

beforeEach(function (): void {
    $this->fixtures = purchasingFixtures();
    $this->manager = userWithRole('manager');
    $this->owner = ownerUser();
});

it('flags open orders past their expected date to managers and owners', function (): void {
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2));
    app(PurchaseOrderService::class)->send($this->manager, $order);
    $order->refresh()->forceFill(['expected_date' => now()->subDays(3)->toDateString()])->save();

    (new FlagOverduePurchaseOrders)->handle(app(PurchaseOrderService::class));

    expect($order->refresh()->isOverdue())->toBeTrue()
        ->and($this->manager->fresh()->notifications()->count())->toBeGreaterThan(0);
});

it('does not flag orders that are on time', function (): void {
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2));
    app(PurchaseOrderService::class)->send($this->manager, $order);

    (new FlagOverduePurchaseOrders)->handle(app(PurchaseOrderService::class));

    expect($order->refresh()->isOverdue())->toBeFalse()
        ->and($this->manager->fresh()->notifications()->count())->toBe(0);
});

it('generates the reorder list from the scheduled job', function (): void {
    (new GenerateReorderSuggestions)->handle(app(ReorderService::class));

    expect(PurchaseOrder::query()->count())->toBe(0);
});
