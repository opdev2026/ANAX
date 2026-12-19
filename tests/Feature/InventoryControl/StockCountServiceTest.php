<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\CountLineStatus;
use App\Enums\MovementType;
use App\Enums\StockCountState;
use App\Enums\StockCountType;
use App\Events\CountVarianceFlagged;
use App\Events\StockCountPosted;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Approvals\ApprovalException;
use App\Services\Approvals\ApprovalService;
use App\Services\Inventory\InventoryException;
use App\Services\Inventory\InventoryService;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\StockCountService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse);
    $this->product = icProduct();
    $this->owner = ownerUser();
    $this->counter = icUser('inventory');
    $this->counterTwo = icUser('inventory');
    $this->manager = icUser('manager');
    $this->counts = app(StockCountService::class);

    icReceive($this->product, $this->bin, 100, 500);
});

/**
 * A scheduled full count of the warehouse, started so it is ready to be counted.
 */
function startedCount(array $attributes = []): StockCount
{
    $count = test()->counts->schedule(test()->owner, [
        'warehouse_id' => test()->warehouse->getKey(),
        'type' => StockCountType::Full,
        ...$attributes,
    ]);

    return test()->counts->start(test()->owner, $count);
}

/**
 * Counter one counts a line outside tolerance; counter two recounts it to the final quantity.
 */
function recountedLine(StockCount $count, Product $product, Location $bin, float $counted, float $final): StockCountLine
{
    $lot = Lot::query()->where('product_id', $product->getKey())->firstOrFail();
    $line = test()->counts->recordCount(test()->counter, $count, $bin, $product, $lot, null, $counted);

    return test()->counts->recordRecount(test()->counterTwo, $line, $final);
}

function lineFor(StockCount $count, Location $bin): StockCountLine
{
    return StockCountLine::query()->where('stock_count_id', $count->getKey())->where('location_id', $bin->getKey())->firstOrFail();
}

it('snapshots expected quantities into lines when the count starts', function (): void {
    $count = startedCount();

    expect($count->state)->toBe(StockCountState::Counting)
        ->and(lineFor($count, $this->bin)->expected_qty)->toEqualWithDelta(100.0, 0.0001);
});

it('never exposes expected quantities through the counter-facing line data', function (): void {
    $count = startedCount();
    $line = lineFor($count, $this->bin);

    $visible = $this->counts->binLines($count, $this->bin)->first()->toArray();

    expect($visible)->not->toHaveKey('expected_qty')
        ->and($visible)->not->toHaveKey('variance_qty')
        ->and($visible)->not->toHaveKey('variance_value_cents')
        ->and(json_encode($visible))->not->toContain('"expected_qty"');
});

it('accepts a count inside tolerance without flagging it', function (): void {
    Event::fake([CountVarianceFlagged::class]);
    $count = startedCount();

    $lot = Lot::query()->firstOrFail();
    $line = $this->counts->recordCount($this->counter, $count, $this->bin, $this->product, $lot, null, 100.0);

    expect($line->status)->toBe(CountLineStatus::Counted);
    Event::assertNotDispatched(CountVarianceFlagged::class);
});

it('flags a count outside tolerance for recount and alerts', function (): void {
    Event::fake([CountVarianceFlagged::class]);
    $count = startedCount();
    $lot = Lot::query()->firstOrFail();

    $line = $this->counts->recordCount($this->counter, $count, $this->bin, $this->product, $lot, null, 80.0);

    expect($line->status)->toBe(CountLineStatus::Recount);
    Event::assertDispatched(CountVarianceFlagged::class);
});

it('refuses a recount by the same person who counted, and accepts one by a different person', function (): void {
    $count = startedCount();
    $lot = Lot::query()->firstOrFail();
    $line = $this->counts->recordCount($this->counter, $count, $this->bin, $this->product, $lot, null, 80.0);

    expect(fn () => $this->counts->recordRecount($this->counter, $line, 80.0))
        ->toThrow(InventoryControlException::class);

    $final = $this->counts->recordRecount($this->counterTwo, $line->refresh(), 82.0);

    expect($final->status)->toBe(CountLineStatus::Final)
        ->and((float) $final->variance_qty)->toEqualWithDelta(-18.0, 0.0001);
});

it('refuses counting a line twice from a different person', function (): void {
    $count = startedCount();
    $lot = Lot::query()->firstOrFail();
    $this->counts->recordCount($this->counter, $count, $this->bin, $this->product, $lot, null, 100.0);

    expect(fn () => $this->counts->recordCount($this->counterTwo, $count, $this->bin, $this->product, $lot, null, 100.0))
        ->toThrow(InventoryControlException::class);
});

it('keeps stock out of a counted bin until the count is posted or cancelled', function (): void {
    $count = startedCount(['freeze_movements' => true]);

    expect($this->bin->refresh()->is_frozen)->toBeTrue()
        ->and(fn () => app(InventoryService::class)->issue($this->owner, Lot::query()->firstOrFail(), $this->bin, 1.0))
        ->toThrow(InventoryException::class, 'frozen');

    $this->counts->cancel($this->owner, $count);

    expect($this->bin->refresh()->is_frozen)->toBeFalse();
});

it('refuses a put-away of stock into a frozen bin', function (): void {
    startedCount(['freeze_movements' => true]);

    expect(fn () => icReceive($this->product, $this->bin, 5, 500))
        ->toThrow(InventoryException::class, 'frozen');
});

it('refuses to submit a count while a line is still waiting for a count', function (): void {
    $count = startedCount();

    expect(fn () => $this->counts->submitForReview($this->owner, $count))
        ->toThrow(InventoryControlException::class);
});

it('posts one count adjustment per variance line and releases the bin', function (): void {
    Event::fake([StockCountPosted::class]);
    $count = startedCount(['freeze_movements' => true]);
    recountedLine($count, $this->product, $this->bin, 80.0, 80.0);

    $count = $this->counts->submitForReview($this->owner, $count->refresh());
    $this->counts->setLineReason($this->manager, lineFor($count, $this->bin), icReason('COUNT_VARIANCE'));
    $this->counts->approve($this->manager, $count->refresh());
    $this->counts->post($this->manager, $count->refresh());

    expect($count->refresh()->state)->toBe(StockCountState::Posted)
        ->and($this->bin->refresh()->is_frozen)->toBeFalse()
        ->and(icOnHand($this->bin, $this->product))->toEqualWithDelta(80.0, 0.0001)
        ->and(StockMovement::query()->where('type', MovementType::CountAdjustment->value)->count())->toBe(1);

    Event::assertDispatched(StockCountPosted::class, function (StockCountPosted $event): bool {
        return count($event->postings) === 1
            && $event->postings[0]['qty'] === -20.0
            && $event->postings[0]['value_cents'] === -10000;
    });
});

it('refuses to approve a variance without a reason code', function (): void {
    $count = startedCount();
    recountedLine($count, $this->product, $this->bin, 80.0, 80.0);
    $count = $this->counts->submitForReview($this->owner, $count->refresh());

    expect(fn () => $this->counts->approve($this->manager, $count))
        ->toThrow(InventoryControlException::class);
});

it('sends a count over the approval limit to the approval engine, and posts only after the owner decides', function (): void {
    $bigProduct = icProduct();
    icReceive($bigProduct, $this->bin, 100, 10_000_00);
    $count = startedCount(['scope' => ['products' => [$bigProduct->getKey()]]]);
    recountedLine($count, $bigProduct, $this->bin, 50.0, 50.0);
    $count = $this->counts->submitForReview($this->owner, $count->refresh());
    $this->counts->setLineReason($this->manager, StockCountLine::query()->where('stock_count_id', $count->getKey())->firstOrFail(), icReason('COUNT_VARIANCE'));

    $this->counts->approve($this->manager, $count->refresh());

    expect($count->refresh()->state)->toBe(StockCountState::Review)
        ->and($count->pendingApproval())->not->toBeNull()
        ->and($count->pendingApproval()->rule_key)->toBe(ApprovalRuleKey::CountVariance);

    app(ApprovalService::class)->approve($count->pendingApproval(), $this->owner);

    expect($count->refresh()->state)->toBe(StockCountState::Approved);
});

it('refuses a count approval by the person who raised the approval request', function (): void {
    $bigProduct = icProduct();
    icReceive($bigProduct, $this->bin, 100, 10_000_00);
    $count = startedCount(['scope' => ['products' => [$bigProduct->getKey()]]]);
    recountedLine($count, $bigProduct, $this->bin, 50.0, 50.0);
    $count = $this->counts->submitForReview($this->owner, $count->refresh());
    $this->counts->setLineReason($this->manager, StockCountLine::query()->where('stock_count_id', $count->getKey())->firstOrFail(), icReason('COUNT_VARIANCE'));
    $this->counts->approve($this->manager, $count->refresh());

    expect(fn () => app(ApprovalService::class)->approve($count->pendingApproval(), $this->manager))
        ->toThrow(ApprovalException::class);
});

it('does not let a counter post a count', function (): void {
    $count = startedCount();
    $count->forceFill(['state' => StockCountState::Approved])->save();

    expect(fn () => $this->counts->post($this->counter, $count->refresh()))
        ->toThrow(AuthorizationException::class);
});

it('posts an opening count as opening balances starting from zero', function (): void {
    $openingWarehouse = Warehouse::factory()->create();
    $openingBin = icBin($openingWarehouse);
    $openingProduct = icProduct(['is_lot_tracked' => false]);

    $count = $this->counts->schedule($this->owner, [
        'warehouse_id' => $openingWarehouse->getKey(),
        'type' => StockCountType::Opening,
    ]);
    $count = $this->counts->start($this->owner, $count);
    $openingLine = $this->counts->recordCount($this->counter, $count, $openingBin, $openingProduct, null, null, 40.0);
    $this->counts->recordRecount($this->counterTwo, $openingLine, 40.0);
    $count = $this->counts->submitForReview($this->owner, $count->refresh());
    $this->counts->setLineReason($this->manager, lineFor($count, $openingBin), icReason('FOUND'));

    $this->counts->approve($this->manager, $count->refresh());
    $this->counts->post($this->manager, $count->refresh());

    expect(icOnHand($openingBin, $openingProduct))->toEqualWithDelta(40.0, 0.0001)
        ->and(StockMovement::query()->where('type', MovementType::OpeningBalance->value)->exists())->toBeTrue();
});
