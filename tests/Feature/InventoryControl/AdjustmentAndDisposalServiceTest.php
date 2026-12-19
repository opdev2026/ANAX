<?php

use App\Enums\AdjustmentState;
use App\Enums\DisposalState;
use App\Enums\DisposalType;
use App\Enums\MovementType;
use App\Events\DisposalPosted;
use App\Events\StockAdjustmentPosted;
use App\Models\Lot;
use App\Models\StockAdjustment;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalService;
use App\Services\InventoryControl\AdjustmentService;
use App\Services\InventoryControl\DisposalService;
use App\Services\InventoryControl\InventoryControlException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse);
    $this->product = icProduct();
    $this->requester = icUser('inventory');
    $this->manager = icUser('manager');
    $this->adjustments = app(AdjustmentService::class);
    $this->disposals = app(DisposalService::class);

    icReceive($this->product, $this->bin, 50, 400);
    $this->lot = Lot::query()->where('product_id', $this->product->getKey())->firstOrFail();
});

it('does not move stock when an adjustment is submitted, only after a manager approves it', function (): void {
    $adjustment = $this->adjustments->quickAdjustment($this->requester, $this->warehouse, $this->lot, $this->bin, -5.0, icReason('DAMAGE'));

    expect($adjustment->state)->toBe(AdjustmentState::PendingApproval)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(50.0, 0.0001);

    Event::fake([StockAdjustmentPosted::class]);
    $this->adjustments->approve($this->manager, $adjustment);

    expect($adjustment->refresh()->state)->toBe(AdjustmentState::Posted)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(45.0, 0.0001)
        ->and(StockAdjustment::query()->findOrFail($adjustment->getKey())->movements()->where('type', MovementType::Adjustment->value)->count())->toBe(1);

    Event::assertDispatched(StockAdjustmentPosted::class, fn (StockAdjustmentPosted $event): bool => $event->postings[0]['value_cents'] === -2000);
});

it('refuses an adjustment approval by the person who requested it', function (): void {
    $adjustment = $this->adjustments->quickAdjustment($this->manager, $this->warehouse, $this->lot, $this->bin, -5.0, icReason('DAMAGE'));

    expect(fn () => app(ApprovalService::class)->approve($adjustment->pendingApproval(), $this->manager))
        ->toThrow(ApprovalException::class);
    expect(icOnHand($this->bin, $this->product))->toEqualWithDelta(50.0, 0.0001);
});

it('refuses to submit an adjustment with no lines', function (): void {
    $adjustment = $this->adjustments->create($this->requester, [
        'warehouse_id' => $this->warehouse->getKey(),
        'reason_code_id' => icReason('DAMAGE')->getKey(),
    ]);

    expect(fn () => $this->adjustments->submit($this->requester, $adjustment))
        ->toThrow(InventoryControlException::class);
});

it('refuses a disposal of type disposal without a photo, and accepts one with a photo', function (): void {
    $disposal = $this->disposals->create($this->requester, [
        'type' => DisposalType::Disposal,
        'warehouse_id' => $this->warehouse->getKey(),
        'reason_code_id' => icReason('DAMAGED', 'disposal')->getKey(),
    ]);
    $this->disposals->addLine($disposal, $this->lot, $this->bin, 3.0);

    expect(fn () => $this->disposals->submit($this->requester, $disposal))
        ->toThrow(InventoryControlException::class, 'photo');

    $photo = UploadedFile::fake()->image('damage.jpg');
    $submitted = $this->disposals->submit($this->requester, $disposal->refresh(), $photo);

    expect($submitted->state)->toBe(DisposalState::PendingApproval)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(50.0, 0.0001);
});

it('refuses a sample without a recipient', function (): void {
    $disposal = $this->disposals->create($this->requester, [
        'type' => DisposalType::Sample,
        'warehouse_id' => $this->warehouse->getKey(),
        'reason_code_id' => icReason('SAMPLE', 'disposal')->getKey(),
    ]);
    $this->disposals->addLine($disposal, $this->lot, $this->bin, 1.0);

    expect(fn () => $this->disposals->submit($this->requester, $disposal))
        ->toThrow(InventoryControlException::class, 'recipient');
});

it('issues a sample with its own movement type and posts the GL payload after approval', function (): void {
    $disposal = $this->disposals->create($this->requester, [
        'type' => DisposalType::Sample,
        'warehouse_id' => $this->warehouse->getKey(),
        'reason_code_id' => icReason('SAMPLE', 'disposal')->getKey(),
        'recipient_name' => 'Trade show buyer',
    ]);
    $this->disposals->addLine($disposal, $this->lot, $this->bin, 4.0);
    $this->disposals->submit($this->requester, $disposal->refresh());

    Event::fake([DisposalPosted::class]);
    $this->disposals->approve($this->manager, $disposal->refresh());

    expect($disposal->refresh()->state)->toBe(DisposalState::Posted)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(46.0, 0.0001)
        ->and(StockMovement::query()->where('type', MovementType::Sample->value)->count())->toBe(1);

    Event::assertDispatched(DisposalPosted::class, fn (DisposalPosted $event): bool => $event->postings[0]['qty'] === 4.0
        && $event->postings[0]['value_cents'] === 1600);
});

it('does not issue a disposal until it is approved, and a rejected disposal never moves stock', function (): void {
    $disposal = $this->disposals->create($this->requester, [
        'type' => DisposalType::InternalUse,
        'warehouse_id' => $this->warehouse->getKey(),
        'reason_code_id' => icReason('INTERNAL_USE', 'disposal')->getKey(),
    ]);
    $this->disposals->addLine($disposal, $this->lot, $this->bin, 2.0);
    $this->disposals->submit($this->requester, $disposal->refresh());

    expect(icOnHand($this->bin, $this->product))->toEqualWithDelta(50.0, 0.0001);

    $this->disposals->reject($this->manager, $disposal->refresh(), 'Not needed');

    expect($disposal->refresh()->state)->toBe(DisposalState::Rejected)
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(50.0, 0.0001);
});
