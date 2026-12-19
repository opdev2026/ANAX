<?php

use App\Enums\PurchaseOrderState;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\VendorDeposit;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Purchasing\PurchasingException;
use App\Services\Purchasing\VendorDepositService;
use App\Services\Purchasing\VendorPerformanceService;

require_once __DIR__.'/PurchasingFixtures.php';

beforeEach(function (): void {
    $this->fixtures = purchasingFixtures();
    $this->manager = userWithRole('manager');
});

function approvedOrder(array $fixtures, User $creator, float $uomQty = 2, int $unitCostCents = 1000): PurchaseOrder
{
    return app(PurchaseOrderService::class)->submit($creator, draftPurchaseOrder($fixtures, $creator, $uomQty, $unitCostCents));
}

it('records a deposit against an approved order and updates the order deposit', function (): void {
    $order = approvedOrder($this->fixtures, $this->manager);

    $deposit = app(VendorDepositService::class)->record($this->manager, [
        'purchase_order_id' => $order->getKey(),
        'amount_cents' => 1000,
        'method' => 'ach',
        'paid_on' => now()->toDateString(),
    ]);

    expect($deposit->number)->toStartWith('VDP-')
        ->and($deposit->vendor_id)->toBe($order->vendor_id)
        ->and($order->refresh()->deposit_cents)->toBe(1000);
});

it('refuses a deposit larger than the order total', function (): void {
    $order = approvedOrder($this->fixtures, $this->manager, uomQty: 2, unitCostCents: 1000);

    expect(fn () => app(VendorDepositService::class)->record($this->manager, [
        'purchase_order_id' => $order->getKey(),
        'amount_cents' => $order->total_cents + 1,
        'method' => 'ach',
    ]))->toThrow(PurchasingException::class);

    expect(VendorDeposit::query()->count())->toBe(0);
});

it('refuses a deposit against a draft order', function (): void {
    $draft = draftPurchaseOrder($this->fixtures, $this->manager);

    expect(fn () => app(VendorDepositService::class)->record($this->manager, [
        'purchase_order_id' => $draft->getKey(),
        'amount_cents' => 100,
        'method' => 'ach',
    ]))->toThrow(PurchasingException::class);
});

it('reports on-time delivery, fill rate and rejected quantity for a vendor', function (): void {
    $service = app(PurchaseOrderService::class);
    $order = approvedOrder($this->fixtures, $this->manager, uomQty: 2, unitCostCents: 1000);
    $service->send($this->manager, $order);

    $line = $order->refresh()->lines->sole();
    $service->recordReceipt($line, 48.0);

    $metrics = app(VendorPerformanceService::class)->forVendor(
        $this->fixtures['vendor'],
        now()->subMonth(),
        now()->addMonth(),
    );

    expect($metrics['orders'])->toBe(1)
        ->and($metrics['on_time_percent'])->toBe(100.0)
        ->and($metrics['fill_rate_percent'])->toBe(100.0)
        ->and($metrics['rejected_qty_percent'])->toBe(0.0);

    expect($order->refresh()->state)->toBe(PurchaseOrderState::Received);
});
