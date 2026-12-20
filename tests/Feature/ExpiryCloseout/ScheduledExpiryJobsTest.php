<?php

use App\Enums\LotStage;
use App\Jobs\ApplyMarkdownRules;
use App\Jobs\GenerateCloseoutReview;
use App\Jobs\ProposeNrvWritedowns;
use App\Jobs\StageLotsNightly;
use App\Models\CloseoutReview;
use App\Models\LotStageHistory;
use App\Models\MarkdownRule;
use App\Models\NrvWritedown;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductUnit;
use App\Services\Closeout\CloseoutReviewService;
use App\Services\Closeout\NrvWritedownService;
use App\Services\Expiry\LotStagingService;
use App\Services\Pricing\MarkdownService;
use App\Settings\InventorySettings;
use App\Support\Scheduling\SystemActor;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

require_once __DIR__.'/ExpiryCloseoutFixtures.php';

/*
| The nightly and weekly jobs: each is safe to run twice, the closeout review runs only on the configured weekday, and
| every job is on the schedule at the stated time.
*/

beforeEach(function (): void {
    ecReferenceData();

    $this->owner = ownerUser();
    $this->actingAs($this->owner);

    $this->warehouse = ecWarehouse();
    $this->bin = icBin($this->warehouse);
    $this->product = ecDatedProduct();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

it('stages lots nightly and leaves the same result when run again the same night', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 20);

    (new StageLotsNightly)->handle(app(LotStagingService::class));
    $historyAfterFirst = LotStageHistory::query()->count();

    (new StageLotsNightly)->handle(app(LotStagingService::class));

    expect($lot->refresh()->stage)->toBe(LotStage::Closeout)
        ->and(LotStageHistory::query()->count())->toBe($historyAfterFirst);
});

it('proposes write-downs nightly and proposes nothing new the second time', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 20, 900);
    $unit = ProductUnit::factory()->piece()->create(['product_id' => $this->product->getKey()]);
    $retail = PriceList::factory()->retail()->create();
    PriceListItem::factory()->forList($retail)->forUnit($unit)->priced(1000)->create();
    app(MarkdownService::class)->applyRule(
        $lot,
        MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(),
        $this->owner,
    );

    (new ProposeNrvWritedowns)->handle(app(NrvWritedownService::class));
    (new ProposeNrvWritedowns)->handle(app(NrvWritedownService::class));

    expect(NrvWritedown::query()->where('lot_id', $lot->getKey())->count())->toBe(1);
});

it('generates the closeout review only on the configured weekday', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($dated, 20);
    app(LotStagingService::class)->stageNightly($this->owner);

    $settings = app(InventorySettings::class);
    $settings->closeout_review_weekday = 'monday';
    $settings->save();

    Carbon::setTestNow(Carbon::parse('2026-12-22 06:00:00')); // a Tuesday
    (new GenerateCloseoutReview)->handle(app(CloseoutReviewService::class), $settings);

    expect(CloseoutReview::query()->count())->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-21 06:00:00')); // the Monday
    (new GenerateCloseoutReview)->handle(app(CloseoutReviewService::class), $settings);
    (new GenerateCloseoutReview)->handle(app(CloseoutReviewService::class), $settings);

    expect(CloseoutReview::query()->count())->toBe(1);
});

it('runs the expiry jobs on the schedule at the stated times', function (): void {
    $events = collect(app(Schedule::class)->events());

    $expressionFor = fn (string $job): ?string => $events
        ->first(fn ($event): bool => $event->description === $job)?->expression;

    expect($expressionFor(StageLotsNightly::class))->toBe('0 1 * * *')
        ->and($expressionFor(ApplyMarkdownRules::class))->toBe('30 1 * * *')
        ->and($expressionFor(ProposeNrvWritedowns::class))->toBe('0 2 * * *')
        ->and($expressionFor(GenerateCloseoutReview::class))->toBe('0 6 * * *');
});

it('acts as the first active owner for scheduled jobs and refuses when there is none', function (): void {
    expect(SystemActor::user()->is($this->owner))->toBeTrue();

    $this->owner->removeRole('owner');

    expect(fn () => SystemActor::user())->toThrow(RuntimeException::class);
});
