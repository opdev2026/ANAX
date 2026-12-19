<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\LocationType;
use App\Enums\LotStage;
use App\Enums\PurchaseOrderState;
use App\Enums\ReceiptLineOutcome;
use App\Enums\ReceiptState;
use App\Enums\StockStatus;
use App\Events\GoodsReceived;
use App\Models\ApprovalRequest;
use App\Models\LabelPrintJob;
use App\Models\Lot;
use App\Models\ProductStockSummary;
use App\Models\PutawayTask;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Models\ReceiptLineLot;
use App\Models\User;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalService;
use App\Services\Receiving\ReceivingException;
use App\Services\Receiving\ReceivingService;
use App\Services\Warehouse\PutawayService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/ReceivingFixtures.php';

beforeEach(function (): void {
    $this->setup = receivingSetup();
    $this->receiver = receivingUser('inventory');
    $this->manager = receivingUser('manager');
    $this->warehouse = $this->setup['warehouse'];
    $this->product = $this->setup['product'];
    $this->receiving = systemLocationOf($this->warehouse, LocationType::Receiving);
    $this->quarantine = systemLocationOf($this->warehouse, LocationType::Quarantine);
    $this->damaged = systemLocationOf($this->warehouse, LocationType::Damaged);
    $this->returns = systemLocationOf($this->warehouse, LocationType::Returns);
});

/**
 * A draft receipt against the setup order, with the given cartons scanned in one line.
 */
function draftWithCartons(array $setup, User $user, float $cartons): Receipt
{
    $service = app(ReceivingService::class);
    $receipt = $service->startReceipt($user, $setup['po']);
    $service->scanItem($user, $receipt, $setup['barcode'], $cartons);

    return $receipt->refresh();
}

it('refuses to start a receipt against an order that is not sent', function (): void {
    $draft = draftPurchaseOrder($this->setup, $this->owner ?? ownerUser(), 2);

    expect(fn () => app(ReceivingService::class)->startReceipt($this->receiver, $draft))
        ->toThrow(ReceivingException::class);
});

it('turns a carton scan into pieces: 5 cartons of 24 are 120 pieces in stock', function (): void {
    $receipt = draftWithCartons($this->setup, $this->receiver, 5);

    $line = $receipt->lines()->sole();
    expect((float) $line->qty_base)->toBe(120.0)
        ->and((float) $line->uom_qty)->toBe(5.0);

    $receipt->lines->first()?->lots()->create([
        'lot_number' => 'LOT-A',
        'expires_on' => now()->addYear()->toDateString(),
        'qty_base' => 120,
    ]);

    app(ReceivingService::class)->confirm($this->receiver, $receipt);

    expect(productOnHandAt($this->receiving, $this->product, StockStatus::Available))->toBe(120.0);
});

it('splits one line across two lots, each with its own expiry', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 5);
    $line = $receipt->lines()->sole();

    $service->addLot($this->receiver, $line, 96, 'LOT-A', now()->addDays(400));
    $service->addLot($this->receiver, $line, 24, 'LOT-B', now()->addDays(500));

    $service->confirm($this->receiver, $receipt);

    $lots = Lot::query()->where('product_id', $this->product->getKey())->orderBy('lot_number')->get();
    expect($lots)->toHaveCount(2)
        ->and($lots->pluck('lot_number')->all())->toBe(['LOT-A', 'LOT-B'])
        ->and($lots[0]->expires_on->toDateString())->not->toBe($lots[1]->expires_on->toDateString());
});

it('quarantines a lot below the minimum shelf life and asks for a decision', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 2);
    $service->addLot($this->receiver, $receipt->lines()->sole(), 48, 'LOT-SHORT', now()->addDays(10));

    $service->confirm($this->receiver, $receipt);

    $row = ReceiptLineLot::query()->where('lot_number', 'LOT-SHORT')->sole();
    expect($row->is_below_min_shelf_life)->toBeTrue()
        ->and($row->location_id)->toBe($this->quarantine->getKey())
        ->and(Lot::query()->findOrFail($row->lot_id)->stage)->toBe(LotStage::Quarantine)
        ->and(productOnHandAt($this->quarantine, $this->product, StockStatus::Quarantine))->toBe(48.0)
        ->and(productOnHandAt($this->receiving, $this->product))->toBe(0.0)
        ->and(ApprovalRequest::query()->where('rule_key', ApprovalRuleKey::ShortShelfLifeAcceptance->value)->count())->toBe(1);
});

it('accepts a short shelf life lot as closeout: it moves to receiving and gets a put-away task', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 2);
    $service->addLot($this->receiver, $receipt->lines()->sole(), 48, 'LOT-SHORT', now()->addDays(10));
    $service->confirm($this->receiver, $receipt);
    $row = ReceiptLineLot::query()->where('lot_number', 'LOT-SHORT')->sole();

    $service->decideShortShelfLife($this->manager, $row, true, closeoutPriceCents: 450);

    $lot = Lot::query()->findOrFail($row->lot_id);
    expect($lot->stage)->toBe(LotStage::Closeout)
        ->and($lot->closeout_price_cents)->toBe(450)
        ->and(productOnHandAt($this->receiving, $this->product, StockStatus::Available))->toBe(48.0)
        ->and(productOnHandAt($this->quarantine, $this->product))->toBe(0.0)
        ->and(PutawayTask::query()->where('receipt_line_lot_id', $row->getKey())->exists())->toBeTrue();
});

it('rejects a short shelf life lot into the returns location for the vendor return', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 2);
    $service->addLot($this->receiver, $receipt->lines()->sole(), 48, 'LOT-SHORT', now()->addDays(10));
    $service->confirm($this->receiver, $receipt);
    $row = ReceiptLineLot::query()->where('lot_number', 'LOT-SHORT')->sole();

    $service->decideShortShelfLife($this->manager, $row, false, reason: 'Too close to expiry');

    expect(productOnHandAt($this->returns, $this->product, StockStatus::Returned))->toBe(48.0)
        ->and(productOnHandAt($this->quarantine, $this->product))->toBe(0.0)
        ->and($row->refresh()->location_id)->toBe($this->returns->getKey())
        ->and($row->receiptLine->refresh()->outcome)->toBe(ReceiptLineOutcome::Rejected);
});

it('sends damaged units to the damaged location and keeps the photo on the receipt', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 2);
    $line = $receipt->lines()->sole();
    $service->addLot($this->receiver, $line, 48, 'LOT-D', now()->addYear());
    $service->recordDamage($this->receiver, $line, 2, 'Crushed corner');
    $service->attachFile($this->receiver, $receipt, 'damage_photos', UploadedFile::fake()->image('damage.jpg'));

    $service->confirm($this->receiver, $receipt);

    expect(productOnHandAt($this->damaged, $this->product, StockStatus::Damaged))->toBe(2.0)
        ->and(productOnHandAt($this->receiving, $this->product, StockStatus::Available))->toBe(46.0)
        ->and($receipt->refresh()->getMedia('damage_photos'))->toHaveCount(1)
        ->and($receipt->has_discrepancy)->toBeTrue();
});

it('makes a receipt over the tolerance wait for a Manager, then caps the order at what was ordered', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 11); // 264 pieces against 240 ordered
    $service->addLot($this->receiver, $receipt->lines()->sole(), 264, 'LOT-OVER', now()->addYear());

    expect(fn () => $service->confirm($this->receiver, $receipt))
        ->toThrow(ReceivingException::class, 'Waiting for Manager approval');

    $request = ApprovalRequest::query()->where('rule_key', ApprovalRuleKey::OverReceipt->value)->sole();
    app(ApprovalService::class)->approve($request, $this->manager);

    $service->confirm($this->receiver, $receipt);

    $line = ReceiptLine::query()->where('receipt_id', $receipt->getKey())->sole();
    expect(productOnHandAt($this->receiving, $this->product, StockStatus::Available))->toBe(264.0)
        ->and((float) $line->over_receipt_base)->toBe(24.0)
        ->and(ProductStockSummary::query()->where('product_id', $this->product->getKey())->value('qty_on_order'))->toEqualWithDelta(0.0, 0.0001)
        ->and($this->setup['po']->refresh()->state)->toBe(PurchaseOrderState::Received);
});

it('leaves a short delivery partly received with the balance still on order', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 4);
    $service->addLot($this->receiver, $receipt->lines()->sole(), 96, 'LOT-P', now()->addYear());

    $service->confirm($this->receiver, $receipt);

    expect($this->setup['po']->refresh()->state)->toBe(PurchaseOrderState::PartlyReceived)
        ->and(ProductStockSummary::query()->where('product_id', $this->product->getKey())->value('qty_on_order'))->toEqualWithDelta(144.0, 0.0001)
        ->and($receipt->refresh()->has_discrepancy)->toBeTrue();
});

it('holds an unplanned item for a Manager and sets it aside when rejected', function (): void {
    $service = app(ReceivingService::class);
    $other = receivingSetup(); // a second product with its own barcode, not on this order
    $receipt = $service->startReceipt($this->receiver, $this->setup['po']);
    $unplanned = $service->scanItem($this->receiver, $receipt, $other['barcode'], 3);

    expect($unplanned->is_unplanned)->toBeTrue()
        ->and(ApprovalRequest::query()->where('rule_key', ApprovalRuleKey::OverReceipt->value)->where('approvable_id', $unplanned->getKey())->exists())->toBeTrue();

    expect(fn () => $service->confirm($this->receiver, $receipt))->toThrow(ReceivingException::class);

    $request = ApprovalRequest::query()->where('approvable_id', $unplanned->getKey())->sole();
    app(ApprovalService::class)->reject($request, $this->manager, 'Not ordered');

    $service->confirm($this->receiver, $receipt);

    expect($unplanned->refresh()->outcome)->toBe(ReceiptLineOutcome::SetAside)
        ->and(productOnHandAt($this->receiving, $other['product']))->toBe(0.0);
});

it('does not let the requester decide their own shelf-life request', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->manager, 2);
    $service->addLot($this->manager, $receipt->lines()->sole(), 48, 'LOT-SELF', now()->addDays(10));
    $service->confirm($this->manager, $receipt);
    $row = ReceiptLineLot::query()->where('lot_number', 'LOT-SELF')->sole();

    expect(fn () => $service->decideShortShelfLife($this->manager, $row, true, closeoutPriceCents: 450))
        ->toThrow(ApprovalException::class);

    expect(ApprovalRequest::query()->where('approvable_id', $row->getKey())->where('status', 'pending')->exists())->toBeTrue();
});

it('reports the receipt value at ordered cost and queues pallet and carton labels on confirm', function (): void {
    Event::fake([GoodsReceived::class]);
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 5);
    $service->addLot($this->receiver, $receipt->lines()->sole(), 120, 'LOT-V', now()->addYear());

    $service->confirm($this->receiver, $receipt);

    Event::assertDispatched(GoodsReceived::class, function (GoodsReceived $event): bool {
        return $event->valueCents === 6000
            && count($event->lines) === 1
            && $event->lines[0]['qty_base'] === 120.0
            && $event->lines[0]['unit_cost_cents'] === 50;
    });
    expect($receipt->refresh()->state)->toBe(ReceiptState::Confirmed)
        ->and(LabelPrintJob::query()->count())->toBeGreaterThanOrEqual(2);
});

it('refuses to void a receipt once its stock has moved on, and restores the order when it can', function (): void {
    $service = app(ReceivingService::class);
    $receipt = draftWithCartons($this->setup, $this->receiver, 4);
    $service->addLot($this->receiver, $receipt->lines()->sole(), 96, 'LOT-X', now()->addYear());
    $service->confirm($this->receiver, $receipt);

    $service->voidReceipt($this->manager, $receipt, 'Entered in error');

    expect($receipt->refresh()->state)->toBe(ReceiptState::Voided)
        ->and(productOnHandAt($this->receiving, $this->product))->toBe(0.0)
        ->and($this->setup['po']->refresh()->state)->toBe(PurchaseOrderState::Sent);

    $second = draftWithCartons($this->setup, $this->receiver, 2);
    $service->addLot($this->receiver, $second->lines()->sole(), 48, 'LOT-Y', now()->addYear());
    $service->confirm($this->receiver, $second);
    $task = PutawayTask::query()->whereHas('receiptLineLot', fn ($rows) => $rows->where('receipt_line_id', $second->lines()->sole()->getKey()))->sole();
    app(PutawayService::class)->complete($this->receiver, $task, receivingBin($this->warehouse, ['code' => 'BIN-1'])->code);

    expect(fn () => $service->voidReceipt($this->manager, $second, 'Too late'))
        ->toThrow(ReceivingException::class, 'already moved on');
});
