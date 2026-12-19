<?php

use App\Enums\AgreementStatus;
use App\Enums\ApprovalRuleKey;
use App\Enums\PurchaseOrderState;
use App\Models\DistributionAgreement;
use App\Models\ProductStockSummary;
use App\Models\PurchaseOrder;
use App\Models\UserApprovalLimit;
use App\Models\Vendor;
use App\Services\Agreements\AgreementService;
use App\Services\Approvals\ApprovalException;
use App\Services\Purchasing\PurchaseOrderService;
use App\Services\Purchasing\PurchasingException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;

require_once __DIR__.'/PurchasingFixtures.php';

beforeEach(function (): void {
    $this->fixtures = purchasingFixtures();
    $this->manager = userWithRole('manager');
    $this->owner = ownerUser();
    Mail::fake();
});

it('refuses a vendor that is on hold', function (): void {
    $vendor = Vendor::factory()->onHold()->create();

    expect(fn () => app(PurchaseOrderService::class)->create(
        $this->manager,
        ['vendor_id' => $vendor->getKey(), 'warehouse_id' => $this->fixtures['warehouse']->getKey()],
        [purchaseLine($this->fixtures['product'], $this->fixtures['carton'])],
    ))->toThrow(PurchasingException::class);

    expect(PurchaseOrder::query()->count())->toBe(0);
});

it('refuses a product whose only agreements have expired', function (): void {
    $agreement = DistributionAgreement::factory()->expired()->create();
    $agreement->products()->attach($this->fixtures['product']->getKey());

    expect(app(AgreementService::class)->agreementStatusFor($this->fixtures['product']))
        ->toBe(AgreementStatus::Expired);

    expect(fn () => draftPurchaseOrder($this->fixtures, $this->manager))
        ->toThrow(PurchasingException::class);
});

it('keeps the state machine: illegal transitions are refused', function (): void {
    expect(PurchaseOrderState::Draft->canTransitionTo(PurchaseOrderState::Closed))->toBeFalse()
        ->and(PurchaseOrderState::Received->canTransitionTo(PurchaseOrderState::Sent))->toBeFalse()
        ->and(PurchaseOrderState::Cancelled->canTransitionTo(PurchaseOrderState::Draft))->toBeFalse()
        ->and(PurchaseOrderState::Sent->canTransitionTo(PurchaseOrderState::PartlyReceived))->toBeTrue();

    $order = draftPurchaseOrder($this->fixtures, $this->manager);

    expect(fn () => app(PurchaseOrderService::class)->send($this->manager, $order))
        ->toThrow(AuthorizationException::class);
});

it('approves within the submitter limit at once, and sends larger orders for approval', function (): void {
    Notification::fake();
    UserApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(10_000)->create(['user_id' => $this->manager->id]);

    $small = draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2, unitCostCents: 1000);
    $small = app(PurchaseOrderService::class)->submit($this->manager, $small);

    expect($small->state)->toBe(PurchaseOrderState::Approved);

    $large = draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 20, unitCostCents: 1000);
    $large = app(PurchaseOrderService::class)->submit($this->manager, $large);

    expect($large->state)->toBe(PurchaseOrderState::AwaitingApproval)
        ->and($large->pendingApproval())->not->toBeNull();
});

it('never lets the creator approve their own order', function (): void {
    UserApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(10_000)->create(['user_id' => $this->manager->id]);
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 20, unitCostCents: 1000));

    expect(fn () => app(PurchaseOrderService::class)->approve($this->manager, $order))
        ->toThrow(ApprovalException::class);

    $approved = app(PurchaseOrderService::class)->approve($this->owner, $order->refresh());

    expect($approved->state)->toBe(PurchaseOrderState::Approved)
        ->and($approved->approved_by)->toBe($this->owner->id);
});

it('returns a rejected order to draft with the reason to the creator', function (): void {
    Notification::fake();
    UserApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(10_000)->create(['user_id' => $this->manager->id]);
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 20, unitCostCents: 1000));

    $rejected = app(PurchaseOrderService::class)->reject($this->owner, $order->refresh(), 'Too expensive for this month');

    expect($rejected->state)->toBe(PurchaseOrderState::Draft);
});

it('puts the ordered quantity on order on send and releases it on cancel', function (): void {
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2));
    app(PurchaseOrderService::class)->send($this->manager, $order);

    $onOrder = fn (): float => (float) ProductStockSummary::query()
        ->where('product_id', $this->fixtures['product']->getKey())
        ->where('warehouse_id', $this->fixtures['warehouse']->getKey())
        ->sum('qty_on_order');

    expect($onOrder())->toBe(48.0);

    app(PurchaseOrderService::class)->cancel($this->manager, $order->refresh(), 'Vendor cannot supply');

    expect($onOrder())->toBe(0.0);
});

it('refuses to cancel once any line has been received', function (): void {
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2));
    app(PurchaseOrderService::class)->send($this->manager, $order);

    $line = $order->refresh()->lines->sole();
    app(PurchaseOrderService::class)->recordReceipt($line, 10.0);

    expect(fn () => app(PurchaseOrderService::class)->cancel($this->manager, $order->refresh(), 'Changed our mind'))
        ->toThrow(AuthorizationException::class);
});

it('closes the order automatically once every line is received and billed', function (): void {
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2, unitCostCents: 1000));
    app(PurchaseOrderService::class)->send($this->manager, $order);

    $line = $order->refresh()->lines->sole();
    $partly = app(PurchaseOrderService::class)->recordReceipt($line, 24.0);

    expect($partly->state)->toBe(PurchaseOrderState::PartlyReceived);

    app(PurchaseOrderService::class)->recordReceipt($line->refresh(), 24.0);
    $received = PurchaseOrder::query()->findOrFail($order->getKey());

    expect($received->state)->toBe(PurchaseOrderState::Received);

    $closed = app(PurchaseOrderService::class)->markBilled($line->refresh(), 48.0, 2000);

    expect($closed->state)->toBe(PurchaseOrderState::Closed)
        ->and($closed->closed_at)->not->toBeNull();
});

it('keeps a snapshot of each revision and sends an increased total back for approval only above the limit', function (): void {
    Notification::fake();
    UserApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(10_000)->create(['user_id' => $this->manager->id]);
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2, unitCostCents: 1000));
    app(PurchaseOrderService::class)->send($this->manager, $order);

    $revised = app(PurchaseOrderService::class)->revise(
        $this->manager,
        $order->refresh(),
        ['expected_date' => now()->addDays(20)->toDateString()],
        [purchaseLine($this->fixtures['product'], $this->fixtures['carton'], 40, 1000)],
        [],
        'Vendor increased the quantity',
    );

    expect($revised->revision)->toBe(1)
        ->and($revised->revisions()->count())->toBe(1)
        ->and($revised->revisions()->sole()->snapshot['header']['total_cents'])->toBe(2000)
        ->and($revised->state)->toBe(PurchaseOrderState::AwaitingApproval);
});

it('alerts managers and owners when a cost rises above the threshold', function (): void {
    // Last cost is per piece: a carton of 24 at 1500 is 62.50 a piece, a 25% rise on 50.
    $this->fixtures['product']->forceFill(['last_cost_cents' => 50])->save();

    draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2, unitCostCents: 1500);

    expect($this->owner->fresh()->notifications()->count())->toBeGreaterThan(0);
});

it('lets the owner\'s orders auto-approve when no owner limit is set', function (): void {
    $order = app(PurchaseOrderService::class)->submit($this->owner, draftPurchaseOrder($this->fixtures, $this->owner, uomQty: 200, unitCostCents: 1000));

    expect($order->state)->toBe(PurchaseOrderState::Approved)
        ->and($order->approved_by)->toBe($this->owner->id)
        ->and($order->pendingApproval())->toBeNull();
});

it('releases the open quantity from on order when the order is short closed', function (): void {
    $service = app(PurchaseOrderService::class);
    $order = $service->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2));
    $service->send($this->manager, $order);

    $service->recordReceipt($order->refresh()->lines->sole(), 24.0);

    $onOrder = fn (): float => (float) ProductStockSummary::query()
        ->where('product_id', $this->fixtures['product']->getKey())
        ->where('warehouse_id', $this->fixtures['warehouse']->getKey())
        ->sum('qty_on_order');

    expect($onOrder())->toBe(24.0);

    $closed = $service->shortClose($this->manager, $order->refresh(), 'Vendor cannot fill the rest');

    expect($onOrder())->toBe(0.0)
        ->and($closed->state)->not->toBe(PurchaseOrderState::PartlyReceived);
});
