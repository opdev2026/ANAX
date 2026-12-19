<?php

use App\Enums\AbcClass;
use App\Enums\KitBuildState;
use App\Enums\LocationType;
use App\Enums\MovementType;
use App\Enums\ReplenishmentTaskStatus;
use App\Enums\StockCountState;
use App\Models\KitBuild;
use App\Models\KitBuildLine;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ProductAbcClass;
use App\Models\ReplenishmentTask;
use App\Models\StockCount;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use App\Services\InventoryControl\AbcClassService;
use App\Services\InventoryControl\InventoryControlException;
use App\Services\InventoryControl\KitService;
use App\Services\InventoryControl\ReplenishmentService;
use App\Services\InventoryControl\StockCountService;

require_once __DIR__.'/InventoryControlFixtures.php';

beforeEach(function (): void {
    icReferenceData();

    $this->warehouse = Warehouse::factory()->create();
    $this->owner = ownerUser();
    $this->inventory = icUser('inventory');
    $this->kits = app(KitService::class);
    $this->replenishment = app(ReplenishmentService::class);
    $this->bin = icBin($this->warehouse);
});

/**
 * A kit of one piece of A and one of B, with A (two lots, the earlier expiring first) and B in stock.
 *
 * @return array{kit: Product, a: Product, b: Product, aUnits: array, bUnits: array, kitUnits: array}
 */
function kitFixture(): array
{
    $a = icProduct();
    $b = icProduct();
    $kit = icProduct(['is_kit' => true, 'is_lot_tracked' => false]);
    $aUnits = icUnits($a, 12);
    $bUnits = icUnits($b, 12);

    icReceive($a, test()->bin, 4, 300, ['expires_on' => now()->addDays(30)->toDateString()]);
    icReceive($a, test()->bin, 10, 400, ['expires_on' => now()->addDays(90)->toDateString()]);
    icReceive($b, test()->bin, 10, 200);

    test()->kits->setComponents(test()->owner, $kit, [
        ['component_product_id' => $a->getKey(), 'component_unit_id' => $aUnits['piece']->getKey(), 'qty' => 2],
        ['component_product_id' => $b->getKey(), 'component_unit_id' => $bUnits['piece']->getKey(), 'qty' => 1],
    ]);

    return ['kit' => $kit, 'a' => $a, 'b' => $b, 'aUnits' => $aUnits, 'bUnits' => $bUnits];
}

it('takes components first-expiring first and builds a kit lot costed at the sum of its components', function (): void {
    $fixture = kitFixture();

    $build = $this->kits->build($this->inventory, $fixture['kit'], 3, $this->bin);

    $kitLot = Lot::query()->findOrFail($build->kit_lot_id);
    $linesCost = (int) KitBuildLine::query()->where('kit_build_id', $build->getKey())
        ->selectRaw('SUM(qty_base * unit_cost_cents) AS total')
        ->value('total');

    expect($build->state)->toBe(KitBuildState::Posted)
        // 6 of A: 4 from the earlier lot, 2 from the later one
        ->and(KitBuildLine::query()->where('kit_build_id', $build->getKey())->where('component_product_id', $fixture['a']->getKey())->count())->toBe(2)
        ->and($build->total_cost_cents)->toBe($linesCost)
        ->and($kitLot->unit_cost_cents)->toBe((int) round($linesCost / 3))
        ->and(icOnHand($this->bin, $fixture['kit']))->toEqualWithDelta(3.0, 0.0001)
        ->and(StockMovement::query()->where('type', MovementType::KitBuild->value)->count())->toBeGreaterThanOrEqual(4);
});

it('gives the kit lot the earliest expiry of its components', function (): void {
    $fixture = kitFixture();

    $build = $this->kits->build($this->inventory, $fixture['kit'], 1, $this->bin);

    $kitLot = Lot::query()->findOrFail($build->kit_lot_id);

    expect($kitLot->expires_on?->toDateString())->toBe(now()->addDays(30)->toDateString());
});

it('traces each kit lot back to the component lots it consumed', function (): void {
    $fixture = kitFixture();

    $build = $this->kits->build($this->inventory, $fixture['kit'], 1, $this->bin);

    $componentLots = KitBuildLine::query()->where('kit_build_id', $build->getKey())->pluck('lot_id')->unique();

    expect($componentLots)->toHaveCount(2)
        ->and($build->kit_lot_id)->not->toBeNull();
});

it('refuses a build when a component is short, and moves nothing', function (): void {
    $fixture = kitFixture();

    expect(fn () => $this->kits->build($this->inventory, $fixture['kit'], 50, $this->bin))
        ->toThrow(InventoryControlException::class);

    expect(icOnHand($this->bin, $fixture['a']))->toEqualWithDelta(14.0, 0.0001)
        ->and(KitBuild::query()->count())->toBe(0);
});

it('previews the picks for a build without moving stock', function (): void {
    $fixture = kitFixture();

    $preview = $this->kits->preview($fixture['kit'], $this->warehouse, 3);
    $aPreview = collect($preview)->firstWhere('component.id', $fixture['a']->getKey());

    expect($aPreview['qty_base'])->toEqualWithDelta(6.0, 0.0001)
        ->and($aPreview['short_base'])->toEqualWithDelta(0.0, 0.0001)
        ->and($aPreview['picks'])->toHaveCount(2)
        ->and(icOnHand($this->bin, $fixture['a']))->toEqualWithDelta(14.0, 0.0001);
});

it('breaks a kit back into its components at their original cost', function (): void {
    $fixture = kitFixture();
    $build = $this->kits->build($this->inventory, $fixture['kit'], 2, $this->bin);
    $aOnHandBefore = icOnHand($this->bin, $fixture['a']);

    $break = $this->kits->breakKit($this->inventory, $build, 1, $this->bin);

    expect($break->state)->toBe(KitBuildState::Posted)
        ->and(icOnHand($this->bin, $fixture['kit']))->toEqualWithDelta(1.0, 0.0001)
        ->and(icOnHand($this->bin, $fixture['a']))->toEqualWithDelta($aOnHandBefore + 2, 0.0001)
        ->and(StockMovement::query()->where('type', MovementType::KitBreak->value)->exists())->toBeTrue();
});

it('refuses a kit with a kit as a component', function (): void {
    $fixture = kitFixture();
    $otherKit = icProduct(['is_kit' => true]);

    expect(fn () => $this->kits->setComponents($this->owner, $fixture['kit'], [
        ['component_product_id' => $otherKit->getKey(), 'component_unit_id' => $fixture['aUnits']['piece']->getKey(), 'qty' => 1],
    ]))->toThrow(InventoryControlException::class);
});

it('opens a refill task for a pick face below minimum, from the oldest bulk stock, and completes it by scanning', function (): void {
    $product = icProduct();
    $units = icUnits($product, 12);
    $bulk = icBin($this->warehouse, ['type' => LocationType::Bulk]);
    $pick = icBin($this->warehouse, [
        'type' => LocationType::PickFace,
        'is_pick_face' => true,
        'fixed_product_id' => $product->getKey(),
        'min_qty' => 10,
        'max_qty' => 24,
    ]);
    icReceive($product, $bulk, 100, 300, ['expires_on' => now()->addDays(40)->toDateString()]);

    expect($this->replenishment->generate())->toBe(1);

    $task = ReplenishmentTask::query()->where('to_location_id', $pick->getKey())->firstOrFail();

    expect((float) $task->qty_base)->toEqualWithDelta(24.0, 0.0001)
        ->and($task->from_location_id)->toBe($bulk->getKey())
        ->and($this->replenishment->generate())->toBe(0);

    expect(fn () => $this->replenishment->complete($this->inventory, $task, $pick, $bulk))
        ->toThrow(InventoryControlException::class);

    $this->replenishment->complete($this->inventory, $task->refresh(), $bulk, $pick);

    expect($task->refresh()->status)->toBe(ReplenishmentTaskStatus::Done)
        ->and(icOnHand($pick, $product))->toEqualWithDelta(24.0, 0.0001);
});

it('classifies products into A, B and C by the share of issued cost in the last twelve months', function (): void {
    $inventory = app(InventoryService::class);
    $values = ['A' => [100, 800], 'B' => [100, 100], 'C' => [100, 60], 'D' => [100, 40]];
    $products = [];

    foreach ($values as $label => [$qty, $cost]) {
        $product = icProduct();
        $products[$label] = $product;
        $lot = icReceive($product, $this->bin, $qty, $cost);
        $inventory->issue($this->owner, lotOf($lot), $this->bin, $qty);
    }

    app(AbcClassService::class)->recalculate();

    expect(ProductAbcClass::query()->where('product_id', $products['A']->getKey())->value('abc_class'))->toBe(AbcClass::A)
        ->and(ProductAbcClass::query()->where('product_id', $products['B']->getKey())->value('abc_class'))->toBe(AbcClass::B)
        ->and(ProductAbcClass::query()->where('product_id', $products['C']->getKey())->value('abc_class'))->toBe(AbcClass::B)
        ->and(ProductAbcClass::query()->where('product_id', $products['D']->getKey())->value('abc_class'))->toBe(AbcClass::C);
});

it('proposes due cycle counts once per class and warehouse, and not again while one is open', function (): void {
    $counts = app(StockCountService::class);
    $first = $counts->proposeDueCycleCounts(now());

    expect($first)->toBeGreaterThanOrEqual(3)
        ->and($counts->proposeDueCycleCounts(now()))->toBe(0)
        ->and(StockCount::query()->where('state', StockCountState::Scheduled->value)->count())->toBe($first);
});
