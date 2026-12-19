<?php

use App\Enums\UserStatus;
use App\Mail\PurchaseOrderMail;
use App\Services\Purchasing\PurchaseOrderDocumentRenderer;
use App\Services\Purchasing\PurchaseOrderService;
use Illuminate\Support\Facades\Mail;

require_once __DIR__.'/PurchasingFixtures.php';

beforeEach(function (): void {
    $this->fixtures = purchasingFixtures();
    $this->manager = userWithRole('manager');
    $this->owner = ownerUser();
});

it('shows the printable order to a user who may view it and see costs', function (): void {
    $order = draftPurchaseOrder($this->fixtures, $this->owner);

    $this->actingAs($this->owner->fresh())
        ->get(route('filament.admin.purchase-orders.document', $order))
        ->assertOk()
        ->assertSee($this->fixtures['vendor']->legal_name)
        ->assertSee('Purchase order');
});

it('refuses the printable order to a role without view_cost', function (): void {
    $order = draftPurchaseOrder($this->fixtures, $this->owner);

    $this->actingAs(userWithRole('inventory')->fresh())
        ->get(route('filament.admin.purchase-orders.document', $order))
        ->assertForbidden();
});

it('redirects a guest away from the printable order', function (): void {
    $order = draftPurchaseOrder($this->fixtures, $this->owner);

    $this->get(route('filament.admin.purchase-orders.document', $order))->assertRedirect();
});

it('refuses the printable order to a deactivated user', function (): void {
    $order = draftPurchaseOrder($this->fixtures, $this->owner);
    $this->owner->forceFill(['status' => UserStatus::Deactivated, 'deactivated_at' => now()])->save();

    $this->actingAs($this->owner->fresh())
        ->get(route('filament.admin.purchase-orders.document', $order))
        ->assertForbidden();
});

it('emails the vendor the order with the document attached as an html file', function (): void {
    Mail::fake();
    $order = app(PurchaseOrderService::class)->submit($this->manager, draftPurchaseOrder($this->fixtures, $this->manager, uomQty: 2));

    app(PurchaseOrderService::class)->send($this->manager, $order, null, 'Please confirm the delivery date.');

    Mail::assertSent(PurchaseOrderMail::class, function (PurchaseOrderMail $mail): bool {
        return $mail->hasTo('orders@vendor.test')
            && count($mail->attachments()) === 1;
    });
});

it('allocates expected charges so the shares add up to the charge total', function (): void {
    $order = draftPurchaseOrder($this->fixtures, $this->owner, uomQty: 3, unitCostCents: 1000);
    $order = app(PurchaseOrderService::class)->update($this->owner, $order, [], [
        ['product_id' => $this->fixtures['product']->getKey(), 'product_unit_id' => $this->fixtures['carton']->getKey(), 'uom_qty' => 3, 'unit_cost_cents' => 1000],
    ], [
        ['type' => 'freight', 'description' => 'Ocean', 'estimated_cents' => 1001, 'allocation_basis' => 'value'],
    ]);

    $shares = app(PurchaseOrderDocumentRenderer::class)->allocateCharges($order);

    expect(array_sum($shares))->toBe(1001);
});
