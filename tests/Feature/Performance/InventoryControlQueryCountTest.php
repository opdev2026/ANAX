<?php

use App\Enums\ReplenishmentTaskStatus;
use App\Enums\StockCountType;
use App\Enums\TransferType;
use App\Filament\Resources\Disposals\Pages\ListDisposals;
use App\Filament\Resources\Disposals\Pages\ViewDisposal;
use App\Filament\Resources\Disposals\RelationManagers\LinesRelationManager as DisposalLinesRelationManager;
use App\Filament\Resources\KitBuilds\Pages\ListKitBuilds;
use App\Filament\Resources\Products\Pages\ViewProduct;
use App\Filament\Resources\Products\RelationManagers\KitComponentsRelationManager;
use App\Filament\Resources\ReplenishmentTasks\Pages\ListReplenishmentTasks;
use App\Filament\Resources\StockAdjustments\Pages\ListStockAdjustments;
use App\Filament\Resources\StockAdjustments\Pages\ViewStockAdjustment;
use App\Filament\Resources\StockAdjustments\RelationManagers\LinesRelationManager as AdjustmentLinesRelationManager;
use App\Filament\Resources\StockCounts\Pages\ListStockCounts;
use App\Filament\Resources\StockCounts\Pages\ViewStockCount;
use App\Filament\Resources\StockCounts\RelationManagers\LinesRelationManager as CountLinesRelationManager;
use App\Filament\Resources\Transfers\Pages\ListTransfers;
use App\Filament\Resources\Transfers\Pages\ViewTransfer;
use App\Filament\Resources\Transfers\RelationManagers\LinesRelationManager as TransferLinesRelationManager;
use App\Filament\Resources\UnitConversions\Pages\ListUnitConversions;
use App\Filament\Warehouse\Pages\CountSheet;
use App\Filament\Warehouse\Pages\ReplenishmentQueue;
use App\Filament\Warehouse\Pages\TransferDesk;
use App\Models\Disposal;
use App\Models\DisposalLine;
use App\Models\KitBuild;
use App\Models\KitComponent;
use App\Models\Lot;
use App\Models\ReplenishmentTask;
use App\Models\StockAdjustment;
use App\Models\StockAdjustmentLine;
use App\Models\StockCount;
use App\Models\StockCountLine;
use App\Models\Transfer;
use App\Models\TransferLine;
use App\Models\UnitConversion;
use App\Models\Warehouse;
use App\Services\InventoryControl\AdjustmentService;
use App\Services\InventoryControl\StockCountService;
use App\Services\InventoryControl\TransferService;
use Livewire\Livewire;

require_once __DIR__.'/../InventoryControl/InventoryControlFixtures.php';

/*
| Phase 07 list pages, relation managers and warehouse pages do not query per row. Each test renders with a few rows,
| adds more rows and renders again: the query count must not grow. Posting a count is the one exception: each counted
| line writes its own ledger movement, so its cost is measured per line instead.
*/

beforeEach(function (): void {
    icReferenceData();

    $this->owner = ownerUser();
    $this->actingAs($this->owner);

    $this->warehouse = Warehouse::factory()->create();
    $this->bin = icBin($this->warehouse);
    $this->product = icProduct();
    icReceive($this->product, $this->bin, 50, 400);
    $this->lot = Lot::query()->where('product_id', $this->product->getKey())->firstOrFail();
});

/**
 * Adds one scheduled stock count for the warehouse.
 */
function icPerfSchedule(Warehouse $warehouse): StockCount
{
    return app(StockCountService::class)->schedule(ownerUser(), [
        'warehouse_id' => $warehouse->getKey(),
        'type' => StockCountType::Full,
        'scheduled_for' => now()->toDateString(),
        'is_blind' => true,
        'freeze_movements' => false,
    ]);
}

it('keeps the stock counts list flat as counts grow', function (): void {
    icPerfSchedule($this->warehouse);

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListStockCounts::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => icPerfSchedule($this->warehouse)),
    );
});

it('keeps the stock count lines relation manager flat as lines grow', function (): void {
    $count = icPerfSchedule($this->warehouse);
    $addLine = fn () => StockCountLine::factory()->create([
        'stock_count_id' => $count->getKey(),
        'location_id' => $this->bin->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'expected_qty' => 10,
    ]);
    $addLine();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(CountLinesRelationManager::class, ['ownerRecord' => $count, 'pageClass' => ViewStockCount::class])->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addLine()),
    );
});

it('keeps the stock adjustments list flat as adjustments grow', function (): void {
    $addAdjustment = fn () => app(AdjustmentService::class)->quickAdjustment(
        $this->owner, $this->warehouse, $this->lot, $this->bin, -1.0, icReason('DAMAGE'),
    );
    $addAdjustment();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListStockAdjustments::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addAdjustment()),
    );
});

it('keeps the stock adjustment lines relation manager flat as lines grow', function (): void {
    $adjustment = StockAdjustment::factory()->create(['warehouse_id' => $this->warehouse->getKey()]);
    $addLine = fn () => StockAdjustmentLine::factory()->create([
        'stock_adjustment_id' => $adjustment->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'location_id' => $this->bin->getKey(),
    ]);
    $addLine();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(AdjustmentLinesRelationManager::class, ['ownerRecord' => $adjustment, 'pageClass' => ViewStockAdjustment::class])->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addLine()),
    );
});

it('keeps the transfers list flat as transfers grow', function (): void {
    $addTransfer = fn () => Transfer::factory()->create(['from_warehouse_id' => $this->warehouse->getKey()]);
    $addTransfer();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListTransfers::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addTransfer()),
    );
});

it('keeps the transfer lines relation manager flat as lines grow', function (): void {
    $transfer = Transfer::factory()->create(['from_warehouse_id' => $this->warehouse->getKey()]);
    $addLine = fn () => TransferLine::factory()->create([
        'transfer_id' => $transfer->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
    ]);
    $addLine();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(TransferLinesRelationManager::class, ['ownerRecord' => $transfer, 'pageClass' => ViewTransfer::class])->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addLine()),
    );
});

it('keeps the disposals list flat as disposals grow', function (): void {
    $addDisposal = fn () => Disposal::factory()->create(['warehouse_id' => $this->warehouse->getKey()]);
    $addDisposal();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListDisposals::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addDisposal()),
    );
});

it('keeps the disposal lines relation manager flat as lines grow', function (): void {
    $disposal = Disposal::factory()->create(['warehouse_id' => $this->warehouse->getKey()]);
    $addLine = fn () => DisposalLine::factory()->create([
        'disposal_id' => $disposal->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'location_id' => $this->bin->getKey(),
    ]);
    $addLine();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(DisposalLinesRelationManager::class, ['ownerRecord' => $disposal, 'pageClass' => ViewDisposal::class])->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addLine()),
    );
});

it('keeps the kit builds list flat as builds grow', function (): void {
    $addBuild = fn () => KitBuild::factory()->create(['warehouse_id' => $this->warehouse->getKey(), 'location_id' => $this->bin->getKey()]);
    $addBuild();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListKitBuilds::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addBuild()),
    );
});

it('keeps the unit conversions list flat as conversions grow', function (): void {
    $addConversion = fn () => UnitConversion::factory()->create([
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'location_id' => $this->bin->getKey(),
    ]);
    $addConversion();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListUnitConversions::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addConversion()),
    );
});

it('keeps the replenishment tasks list flat as tasks grow', function (): void {
    $addTask = fn () => ReplenishmentTask::factory()->create([
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
    ]);
    $addTask();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListReplenishmentTasks::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addTask()),
    );
});

it('keeps the product kit components relation manager flat as components grow', function (): void {
    $kit = icProduct(['is_kit' => true]);
    $addComponent = function () use ($kit): void {
        $component = icProduct();

        KitComponent::factory()->create([
            'kit_product_id' => $kit->getKey(),
            'component_product_id' => $component->getKey(),
            'component_unit_id' => icUnits($component)['piece']->getKey(),
        ]);
    };
    $addComponent();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(KitComponentsRelationManager::class, ['ownerRecord' => $kit, 'pageClass' => ViewProduct::class])->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addComponent()),
    );
});

it('keeps the counter count sheet flat as lines in the bin grow', function (): void {
    $count = icPerfSchedule($this->warehouse);
    app(StockCountService::class)->start($this->owner, $count);
    $counter = icUser('inventory');
    $counter->forceFill(['home_warehouse_id' => $this->warehouse->getKey()])->save();

    $addLine = fn () => StockCountLine::factory()->create([
        'stock_count_id' => $count->getKey(),
        'location_id' => $this->bin->getKey(),
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'expected_qty' => 10,
    ]);
    $addLine();

    $measure = fn () => Livewire::actingAs($counter)
        ->test(CountSheet::class)
        ->set('countId', $count->getKey())
        ->set('binCode', $this->bin->code)
        ->call('scanBin')
        ->assertSuccessful();

    expectQueryCountToStayFlat(
        $measure,
        fn () => collect(range(1, 6))->each(fn () => $addLine()),
    );
});

it('keeps the replenishment queue flat as tasks grow', function (): void {
    $counter = icUser('inventory');
    $counter->forceFill(['home_warehouse_id' => $this->warehouse->getKey()])->save();
    $addTask = fn () => ReplenishmentTask::factory()->create([
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
        'status' => ReplenishmentTaskStatus::Open,
    ]);
    $addTask();

    expectQueryCountToStayFlat(
        fn () => Livewire::actingAs($counter)->test(ReplenishmentQueue::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addTask()),
    );
});

it('keeps the transfer desk flat as transfers grow', function (): void {
    $counter = icUser('inventory');
    $counter->forceFill(['home_warehouse_id' => $this->warehouse->getKey()])->save();
    $destination = icBin($this->warehouse);
    $addTransfer = fn () => app(TransferService::class)->createWithLines($this->owner, [
        'type' => TransferType::BinToBin,
        'from_warehouse_id' => $this->warehouse->getKey(),
    ], [[
        'product_id' => $this->product->getKey(),
        'lot_id' => $this->lot->getKey(),
        'from_location_id' => $this->bin->getKey(),
        'to_location_id' => $destination->getKey(),
        'qty_sent' => 1,
    ]]);
    $addTransfer();

    expectQueryCountToStayFlat(
        fn () => Livewire::actingAs($counter)->test(TransferDesk::class)->assertSuccessful(),
        fn () => collect(range(1, 6))->each(fn () => $addTransfer()),
    );
});

it('starts a count with a flat number of queries however many bins it covers', function (): void {
    $countWithBins = function (int $bins): StockCount {
        $warehouse = Warehouse::factory()->create();
        $product = icProduct();

        foreach (range(1, $bins) as $index) {
            icReceive($product, icBin($warehouse), 5, 300);
        }

        return icPerfSchedule($warehouse);
    };

    $small = $countWithBins(2);
    $large = $countWithBins(12);
    $manager = icUser('manager');

    $smallQueries = countQueries(fn () => app(StockCountService::class)->start($manager, $small));
    $largeQueries = countQueries(fn () => app(StockCountService::class)->start($manager, $large));

    expect($largeQueries)->toBeLessThanOrEqual($smallQueries, "Starting grew from {$smallQueries} to {$largeQueries} queries.");
});

it('posts a count with a bounded number of queries per counted line', function (): void {
    $countWithLines = function (int $lines): StockCount {
        $warehouse = Warehouse::factory()->create();
        $product = icProduct();
        $counts = app(StockCountService::class);
        $owner = ownerUser();
        $manager = icUser('manager');
        $counter = icUser('inventory');

        foreach (range(1, $lines) as $index) {
            icReceive($product, icBin($warehouse), 10, 400);
        }

        $count = icPerfSchedule($warehouse);
        $counts->start($manager, $count);

        foreach (StockCountLine::query()->with(['location', 'product', 'lot'])->where('stock_count_id', $count->getKey())->get() as $line) {
            $counts->recordCount($counter, $count, $line->location, $line->product, $line->lot, null, 9);
        }

        $count = $counts->submitForReview($owner, $count->refresh());

        foreach (StockCountLine::query()->where('stock_count_id', $count->getKey())->get() as $line) {
            $counts->setLineReason($manager, $line, icReason('COUNT_VARIANCE'));
        }

        $counts->approve($manager, $count->refresh());

        return $count->refresh();
    };

    $small = $countWithLines(2);
    $large = $countWithLines(10);
    $manager = icUser('manager');

    $smallQueries = countQueries(fn () => app(StockCountService::class)->post($manager, $small));
    $largeQueries = countQueries(fn () => app(StockCountService::class)->post($manager, $large));

    $perLine = ($largeQueries - $smallQueries) / 8;

    expect($perLine)->toBeLessThanOrEqual(25, "Posting costs {$perLine} queries per line.");
});
