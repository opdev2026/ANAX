<?php

use App\Enums\CloseoutAction;
use App\Filament\Pages\ExpiryDashboard;
use App\Filament\Resources\CloseoutReviews\Pages\ViewCloseoutReview;
use App\Filament\Resources\CloseoutReviews\RelationManagers\LinesRelationManager;
use App\Filament\Resources\Lots\Pages\ListLots;
use App\Filament\Resources\NrvWritedowns\Pages\ListNrvWritedowns;
use App\Filament\Resources\Recalls\Pages\ListRecalls;
use App\Models\CloseoutReview;
use App\Models\CloseoutReviewLine;
use App\Models\MarkdownRule;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductUnit;
use App\Services\Closeout\NrvWritedownService;
use App\Services\Expiry\ExpiryDashboardService;
use App\Services\Expiry\LotStagingService;
use App\Services\Pricing\MarkdownService;
use App\Services\Recall\RecallService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

require_once __DIR__.'/../ExpiryCloseout/ExpiryCloseoutFixtures.php';

/*
| Query counts on the Phase 08 screens and figures stay flat as rows grow: no per-row queries (N+1).
*/

beforeEach(function (): void {
    ecReferenceData();

    $this->owner = ownerUser();
    $this->actingAs($this->owner);

    $this->warehouse = ecWarehouse();
    $this->bin = icBin($this->warehouse);
    $this->product = ecDatedProduct(['is_web_enabled' => true]);
    $this->unit = ProductUnit::factory()->piece()->create(['product_id' => $this->product->getKey()]);

    $retail = PriceList::factory()->retail()->create();
    PriceListItem::factory()->forList($retail)->forUnit($this->unit)->priced(1000)->create();
});

it('keeps the lots list flat as lots grow, with markdowns and expiry columns', function (): void {
    $addLot = function (): void {
        $lot = ecDatedLot($this->product, $this->bin, 5, 20, 900);
        app(MarkdownService::class)->applyRule($lot, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
    };
    $addLot();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListLots::class)->assertSuccessful(),
        fn () => collect(range(1, 5))->each(fn () => $addLot()),
    );
});

it('keeps the recalls list flat as recalls grow', function (): void {
    $addRecall = function (): void {
        $lot = ecDatedLot($this->product, $this->bin, 5, 200);
        app(RecallService::class)->open($this->owner, 'Recall '.fake()->unique()->word(), [$lot->getKey()]);
    };
    $addRecall();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListRecalls::class)->assertSuccessful(),
        fn () => collect(range(1, 5))->each(fn () => $addRecall()),
    );
});

it('keeps the NRV write-downs list flat as write-downs grow', function (): void {
    $addWritedown = function (): void {
        $lot = ecDatedLot($this->product, $this->bin, 5, 20, 900);
        app(MarkdownService::class)->applyRule($lot, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
        app(NrvWritedownService::class)->propose($lot->refresh());
    };
    $addWritedown();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ListNrvWritedowns::class)->assertSuccessful(),
        fn () => collect(range(1, 5))->each(fn () => $addWritedown()),
    );
});

it('keeps the closeout review lines flat as lines grow', function (): void {
    $review = CloseoutReview::query()->create([
        'week_starting' => Carbon::now()->startOfWeek()->toDateString(),
        'warehouse_id' => $this->warehouse->getKey(),
        'state' => CloseoutReview::STATE_OPEN,
    ]);

    $addLine = function () use ($review): void {
        $lot = ecDatedLot($this->product, $this->bin, 5, 20);
        ecSetDaysLeft($lot, 20);
        app(LotStagingService::class)->stageNightly($this->owner);
        CloseoutReviewLine::query()->create([
            'closeout_review_id' => $review->getKey(),
            'lot_id' => $lot->getKey(),
            'product_id' => $this->product->getKey(),
            'qty_base' => 5,
            'unit_cost_cents' => 500,
            'current_price_cents' => 1000,
            'days_to_expiry' => 20,
            'suggested_action' => CloseoutAction::KeepPrice,
        ]);
    };
    $addLine();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(LinesRelationManager::class, ['ownerRecord' => $review, 'pageClass' => ViewCloseoutReview::class])->assertSuccessful(),
        fn () => collect(range(1, 5))->each(fn () => $addLine()),
    );
});

it('keeps the expiry dashboard summary flat as lots grow', function (): void {
    $addLot = fn () => ecDatedLot($this->product, $this->bin, 5, 20);
    $addLot();

    expectQueryCountToStayFlat(
        fn () => app(ExpiryDashboardService::class)->summary(),
        fn () => collect(range(1, 5))->each(fn () => $addLot()),
    );
});

it('loads the expiry dashboard page without per-lot queries', function (): void {
    $addLot = fn () => ecDatedLot($this->product, $this->bin, 5, 20);
    $addLot();

    expectQueryCountToStayFlat(
        fn () => Livewire::test(ExpiryDashboard::class)->assertSuccessful(),
        fn () => collect(range(1, 5))->each(fn () => $addLot()),
    );
});
