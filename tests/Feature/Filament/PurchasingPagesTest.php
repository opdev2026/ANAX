<?php

use App\Enums\ApprovalRuleKey;
use App\Filament\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrders\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\ReorderSuggestions\Pages\ListReorderSuggestions;
use App\Filament\Resources\VendorDeposits\Pages\CreateVendorDeposit;
use App\Filament\Resources\VendorDeposits\Pages\ListVendorDeposits;
use App\Filament\Resources\Vendors\Pages\EditVendor;
use App\Filament\Widgets\OpenPurchaseOrdersWidget;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Models\UserApprovalLimit;
use App\Models\VendorDeposit;
use App\Models\VendorProduct;
use App\Services\Purchasing\PurchaseOrderService;
use Livewire\Livewire;

require_once __DIR__.'/../Purchasing/PurchasingFixtures.php';

beforeEach(function (): void {
    $this->fixtures = purchasingFixtures();
    $this->manager = userWithRole('manager');
    $this->owner = ownerUser();
});

/**
 * The approver scenario: the manager is limited to $10,000, so a larger order waits for the owner.
 */
function orderAwaitingApproval(array $fixtures, User $creator): PurchaseOrder
{
    UserApprovalLimit::factory()->forRule(ApprovalRuleKey::PurchaseOrderOverValue)->valueLimit(10_000)->create(['user_id' => $creator->id]);

    return app(PurchaseOrderService::class)->submit($creator, draftPurchaseOrder($fixtures, $creator, uomQty: 20, unitCostCents: 1000));
}

it('creates a purchase order from the required fields alone, pricing the line from the vendor list', function (): void {
    $this->actingAs($this->manager->fresh());
    VendorProduct::factory()->forUnit($this->fixtures['carton'])->costing(1200)->create([
        'vendor_id' => $this->fixtures['vendor']->getKey(),
        'is_preferred' => true,
    ]);

    Livewire::test(CreatePurchaseOrder::class)
        ->fillForm([
            'vendor_id' => $this->fixtures['vendor']->getKey(),
            'warehouse_id' => $this->fixtures['warehouse']->getKey(),
            'lines' => [[
                'product_id' => $this->fixtures['product']->getKey(),
                'product_unit_id' => $this->fixtures['carton']->getKey(),
                'uom_qty' => 2,
            ]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $order = PurchaseOrder::query()->sole();

    expect($order->lines)->toHaveCount(1)
        ->and($order->lines->sole()->unit_cost_cents)->toBe(1200)
        ->and($order->total_cents)->toBe(2400);
});

it('hides the Approve and Reject actions from the creator, and shows them to the approver', function (): void {
    $order = orderAwaitingApproval($this->fixtures, $this->manager);

    $this->actingAs($this->manager->fresh());
    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionHidden('approve')
        ->assertActionHidden('reject');

    $this->actingAs($this->owner->fresh());
    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()])
        ->assertActionVisible('approve')
        ->assertActionVisible('reject');
});

it('keeps costs away from roles without view_cost', function (): void {
    $inventory = userWithRole('inventory');
    $order = draftPurchaseOrder($this->fixtures, $this->owner);

    $this->actingAs($inventory->fresh());

    Livewire::test(ListPurchaseOrders::class)
        ->assertTableColumnHidden('total_cents')
        ->assertCanSeeTableRecords([$order]);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()])
        ->assertDontSee('Totals')
        ->assertDontSee('Unit cost')
        ->assertActionHidden('print');
});

it('shows the cost sections to the owner', function (): void {
    $order = draftPurchaseOrder($this->fixtures, $this->owner);

    $this->actingAs($this->owner->fresh());

    Livewire::test(ViewPurchaseOrder::class, ['record' => $order->getRouteKey()])
        ->assertSee('Totals')
        ->assertActionVisible('print');
});

it('records a vendor deposit from the create page with only the required fields', function (): void {
    $this->actingAs($this->manager->fresh());

    Livewire::test(CreateVendorDeposit::class)
        ->fillForm([
            'vendor_id' => $this->fixtures['vendor']->getKey(),
            'amount_cents' => '150.00',
            'method' => 'ach',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(VendorDeposit::query()->sole()->amount_cents)->toBe(15000);
});

it('renders the reorder list, deposit list and purchase order list for the owner', function (): void {
    $this->actingAs($this->owner->fresh());

    Livewire::test(ListReorderSuggestions::class)->assertSuccessful();
    Livewire::test(ListVendorDeposits::class)->assertSuccessful();
    Livewire::test(ListPurchaseOrders::class)->assertSuccessful();
});

it('shows the vendor performance widget on the vendor edit page', function (): void {
    $this->actingAs($this->owner->fresh());

    Livewire::test(EditVendor::class, ['record' => $this->fixtures['vendor']->getRouteKey()])
        ->assertSee('On-time delivery');
});

it('shows the open purchasing counts on the dashboard widget', function (): void {
    $this->actingAs($this->owner->fresh());

    Livewire::test(OpenPurchaseOrdersWidget::class)
        ->assertSee('Awaiting approval')
        ->assertSee('Overdue');
});
