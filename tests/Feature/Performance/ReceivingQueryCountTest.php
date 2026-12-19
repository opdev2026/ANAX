<?php

use App\Enums\LocationType;
use App\Filament\Resources\LabelPrintJobs\Pages\ListLabelPrintJobs;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\RelationManagers\ReceiptsRelationManager;
use App\Filament\Resources\PutawayTasks\Pages\ListPutawayTasks;
use App\Filament\Resources\Receipts\Pages\ListReceipts;
use App\Filament\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Resources\Receipts\RelationManagers\LandedCostRelationManager;
use App\Filament\Resources\Receipts\RelationManagers\LinesRelationManager;
use App\Filament\Resources\Receipts\RelationManagers\PutawayTasksRelationManager;
use App\Filament\Warehouse\Pages\PrintLabels;
use App\Filament\Warehouse\Pages\PutawayQueue;
use App\Filament\Warehouse\Pages\ReceivePurchaseOrder;
use App\Models\LabelPrintJob;
use App\Models\PutawayTask;
use App\Models\Receipt;
use App\Models\ReceiptLine;
use App\Services\Receiving\ReceivingService;
use Livewire\Livewire;

require_once __DIR__.'/../Receiving/ReceivingFixtures.php';

/*
| Phase 06 list pages, relation managers and warehouse pages do not query per row.
| Each test seeds rows, measures, adds more rows and measures again: the count must not grow.
*/

beforeEach(function (): void {
    $this->setup = receivingSetup(['min_shelf_life_days' => null]);
    $this->owner = ownerUser();
    $this->receiver = receivingUser('inventory');
    $this->actingAs($this->owner);
});

/**
 * Adds $count confirmed receipts (with one line each) against the setup order.
 */
function addConfirmedReceipts(array $setup, int $count): void
{
    for ($index = 0; $index < $count; $index++) {
        $receipt = Receipt::factory()->forPurchaseOrder($setup['po'])->confirmed()->create();
        ReceiptLine::factory()->for($receipt, 'receipt')->forProductUnit($setup['carton'], 2, 1200)->create([
            'purchase_order_line_id' => $setup['po']->lines()->first()->getKey(),
            'product_id' => $setup['product']->getKey(),
        ]);
    }
}

it('keeps the receipts list flat as receipts grow', function (): void {
    addConfirmedReceipts($this->setup, 1);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListReceipts::class)->assertSuccessful(),
        fn () => addConfirmedReceipts($this->setup, 6),
    );
});

it('keeps the put-away list flat as tasks grow', function (): void {
    $warehouse = $this->setup['warehouse'];
    $receipt = Receipt::factory()->forPurchaseOrder($this->setup['po'])->confirmed()->create();
    $line = ReceiptLine::factory()->for($receipt, 'receipt')->forProductUnit($this->setup['carton'], 2, 1200)->create([
        'purchase_order_line_id' => $this->setup['po']->lines()->first()->getKey(),
        'product_id' => $this->setup['product']->getKey(),
    ]);

    $addTask = fn () => PutawayTask::factory()->create([
        'source_type' => $receipt->getMorphClass(),
        'source_id' => $receipt->getKey(),
        'product_id' => $this->setup['product']->getKey(),
        'qty_base' => 24,
        'suggested_location_id' => receivingBin($warehouse)->getKey(),
    ]);

    $addTask();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListPutawayTasks::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addTask()),
    );
});

it('keeps the label jobs list flat as jobs grow', function (): void {
    LabelPrintJob::factory()->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListLabelPrintJobs::class)->assertSuccessful(),
        fn () => LabelPrintJob::factory()->count(6)->create(),
    );
});

it('keeps the receipt view and its line and put-away relation managers flat as lines grow', function (): void {
    $receipt = Receipt::factory()->forPurchaseOrder($this->setup['po'])->confirmed()->create();
    $addLine = fn () => ReceiptLine::factory()->for($receipt, 'receipt')->forProductUnit($this->setup['carton'], 2, 1200)->create([
        'purchase_order_line_id' => $this->setup['po']->lines()->first()->getKey(),
        'product_id' => $this->setup['product']->getKey(),
    ]);
    $addLine();

    $measure = function () use ($receipt): void {
        Livewire::test(LinesRelationManager::class, ['ownerRecord' => $receipt, 'pageClass' => ViewReceipt::class])->assertSuccessful();
        Livewire::test(PutawayTasksRelationManager::class, ['ownerRecord' => $receipt, 'pageClass' => ViewReceipt::class])->assertSuccessful();
        Livewire::test(LandedCostRelationManager::class, ['ownerRecord' => $receipt, 'pageClass' => ViewReceipt::class])->assertSuccessful();
    };

    expectQueryCountToStayFlat($measure, fn () => collect(range(1, 5))->each(fn () => $addLine()));
});

it('keeps the purchase order receipts relation manager flat as receipts grow', function (): void {
    addConfirmedReceipts($this->setup, 1);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ReceiptsRelationManager::class, ['ownerRecord' => $this->setup['po'], 'pageClass' => ViewPurchaseOrder::class])->assertSuccessful(),
        fn () => addConfirmedReceipts($this->setup, 6),
    );
});

it('keeps the warehouse receive page flat as receivable orders grow', function (): void {
    $measure = fn () => Livewire::actingAs($this->receiver)->test(ReceivePurchaseOrder::class)->assertSuccessful();

    expectQueryCountToStayFlat($measure, function (): void {
        receivingSetup();
    });
});

it('keeps the warehouse put-away queue flat as open tasks grow', function (): void {
    $warehouse = $this->setup['warehouse'];
    $receipt = Receipt::factory()->forPurchaseOrder($this->setup['po'])->confirmed()->create();
    $addTask = fn () => PutawayTask::factory()->create([
        'source_type' => $receipt->getMorphClass(),
        'source_id' => $receipt->getKey(),
        'product_id' => $this->setup['product']->getKey(),
        'qty_base' => 24,
        'suggested_location_id' => receivingBin($warehouse)->getKey(),
        'from_location_id' => systemLocationOf($warehouse, LocationType::Receiving)->getKey(),
    ]);
    $addTask();

    expectQueryCountToStayFlat(
        fn () => Livewire::actingAs($this->receiver)->test(PutawayQueue::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addTask()),
    );
});

it('keeps the warehouse print labels page flat as jobs grow', function (): void {
    LabelPrintJob::factory()->create();

    expectQueryCountToStayFlat(
        fn () => Livewire::actingAs($this->receiver)->test(PrintLabels::class)->assertSuccessful(),
        fn () => LabelPrintJob::factory()->count(6)->create(),
    );
});

it('confirms a receipt with many lines inside a bounded number of queries per line', function (): void {
    $service = app(ReceivingService::class);
    $buildDraft = function (int $lines) use ($service): Receipt {
        $receipt = $service->startReceipt($this->receiver, $this->setup['po']);
        foreach (range(1, $lines) as $index) {
            $line = $service->scanItem($this->receiver, $receipt, $this->setup['barcode'], 1);
            $service->addLot($this->receiver, $line, 24, 'LOT-'.$index, now()->addYear());
        }

        return $receipt;
    };

    $small = $buildDraft(1);
    $smallQueries = countQueries(fn () => $service->confirm($this->receiver, $small));

    $large = $buildDraft(8);
    $largeQueries = countQueries(fn () => $service->confirm($this->receiver, $large));

    $perExtraLine = ($largeQueries - $smallQueries) / 7;

    expect($perExtraLine)->toBeLessThanOrEqual(40, "Confirming costs {$perExtraLine} queries per extra line.");
});
