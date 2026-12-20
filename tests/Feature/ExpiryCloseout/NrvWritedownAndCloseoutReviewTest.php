<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\CloseoutAction;
use App\Enums\WriteDownState;
use App\Events\NrvWritedownApproved;
use App\Models\ApprovalRequest;
use App\Models\CloseoutReview;
use App\Models\CloseoutReviewLine;
use App\Models\Disposal;
use App\Models\Location;
use App\Models\Lot;
use App\Models\LotMarkdown;
use App\Models\MarkdownRule;
use App\Models\NrvWritedown;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Approvals\ApprovalException;
use App\Services\Closeout\CloseoutReviewService;
use App\Services\Closeout\NrvWritedownService;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Expiry\LotStagingService;
use App\Services\Inventory\InventoryService;
use App\Services\Pricing\MarkdownService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/ExpiryCloseoutFixtures.php';

/*
| NRV write-downs (propose from a markdown below cost, approval through the engine, the costing update and the Phase 13
| event) and closeout reviews (generation, decisions, actions and completion).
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

/**
 * A lot whose cost (500) is above its 40% closeout price (600 base less 40%): a write-down is due.
 */
function ecLotBelowCost(Product $product, Location $bin, ProductUnit $unit, float $qty = 10): Lot
{
    return ecDatedLot($product, $bin, $qty, 20, 900);
}

it('proposes a write-down when the closeout price is below cost, and the value is (cost − NRV) × qty', function (): void {
    $lot = ecLotBelowCost($this->product, $this->bin, $this->unit, 10);
    $markdown = MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail();
    app(MarkdownService::class)->applyRule($lot, $markdown, $this->owner);

    $writedown = app(NrvWritedownService::class)->propose($lot->refresh());

    expect($writedown)->toBeInstanceOf(NrvWritedown::class)
        ->and($writedown->state)->toBe(WriteDownState::Proposed)
        ->and($writedown->nrv_per_unit_cents)->toBe(600)
        ->and($writedown->unit_cost_cents)->toBe(900)
        ->and($writedown->writedown_cents)->toBe(3000)
        ->and($writedown->number)->toStartWith('NRV-');
});

it('does not propose when the NRV is at or above cost, or when a proposal is already open', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 20, 100);
    $service = app(NrvWritedownService::class);

    expect($service->propose($lot->refresh()))->toBeNull();

    $below = ecLotBelowCost($this->product, $this->bin, $this->unit, 4);
    $markdown = MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail();
    app(MarkdownService::class)->applyRule($below, $markdown, $this->owner);

    expect($service->propose($below->refresh()))->not->toBeNull()
        ->and($service->propose($below->refresh()))->toBeNull()
        ->and(NrvWritedown::query()->where('lot_id', $below->getKey())->count())->toBe(1);
});

it('proposes nightly once per lot, through the approvals engine with the system as requester', function (): void {
    $lot = ecLotBelowCost($this->product, $this->bin, $this->unit, 10);
    app(MarkdownService::class)->applyRule($lot, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);

    $service = app(NrvWritedownService::class);

    expect($service->proposeNightly())->toBe(1)
        ->and($service->proposeNightly())->toBe(0);

    $request = ApprovalRequest::query()->where('rule_key', ApprovalRuleKey::NrvWritedown->value)->firstOrFail();

    expect($request->requested_by)->toBeNull()
        ->and($request->approvable_type)->toBe((new NrvWritedown)->getMorphClass());
});

it('lets an accountant approve within the limit, posts the write-down and fires the Phase 13 event', function (): void {
    Event::fake([NrvWritedownApproved::class]);
    $lot = ecLotBelowCost($this->product, $this->bin, $this->unit, 10);
    app(MarkdownService::class)->applyRule($lot, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
    $writedown = app(NrvWritedownService::class)->propose($lot->refresh());

    $accountant = userWithRole('accountant');
    app(NrvWritedownService::class)->approve($accountant, $writedown);

    $writedown->refresh();
    $lot->refresh();

    expect($writedown->state)->toBe(WriteDownState::Posted)
        ->and($writedown->approved_by)->toBe($accountant->getKey())
        ->and($writedown->journal_entry_id)->toBeNull()
        ->and($lot->unit_cost_cents)->toBe(600);

    Event::assertDispatched(NrvWritedownApproved::class, fn (NrvWritedownApproved $event): bool => $event->writedown->is($writedown)
        && (int) $event->writedown->writedown_cents === 3000
        && $event->approver->is($accountant));
});

it('writes down only the stock still on hand when part of the lot sold before approval', function (): void {
    Event::fake([NrvWritedownApproved::class]);
    $lot = ecLotBelowCost($this->product, $this->bin, $this->unit, 10);
    app(MarkdownService::class)->applyRule($lot, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
    $writedown = app(NrvWritedownService::class)->propose($lot->refresh());

    app(InventoryService::class)->issue($this->owner, $lot, $this->bin, 6);

    app(NrvWritedownService::class)->approve(userWithRole('accountant'), $writedown);

    expect((float) $writedown->refresh()->qty_base)->toBe(4.0)
        ->and((int) $writedown->writedown_cents)->toBe(1200)
        ->and((int) $this->product->refresh()->average_cost_cents)->toBe(600);

    Event::assertDispatched(NrvWritedownApproved::class, fn (NrvWritedownApproved $event): bool => (int) $event->writedown->writedown_cents === 1200);
});

it('refuses an approval by the user who raised the request', function (): void {
    $lot = ecLotBelowCost($this->product, $this->bin, $this->unit, 10);
    app(MarkdownService::class)->applyRule($lot, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
    $writedown = app(NrvWritedownService::class)->propose($lot->refresh());

    $accountant = userWithRole('accountant');
    $request = ApprovalRequest::query()->where('approvable_id', $writedown->getKey())->firstOrFail();
    $request->forceFill(['requested_by' => $accountant->getKey()])->save();

    expect(fn () => app(NrvWritedownService::class)->approve($accountant, $writedown))->toThrow(ApprovalException::class);
    expect($writedown->refresh()->state)->toBe(WriteDownState::Proposed);
});

it('refuses an approval from a role without approve_nrv_writedown', function (): void {
    $lot = ecLotBelowCost($this->product, $this->bin, $this->unit, 10);
    app(MarkdownService::class)->applyRule($lot, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
    $writedown = app(NrvWritedownService::class)->propose($lot->refresh());

    expect(fn () => app(NrvWritedownService::class)->approve(icUser('inventory'), $writedown))
        ->toThrow(AuthorizationException::class);
});

it('posts a rejected proposal as Rejected with no cost change', function (): void {
    $lot = ecLotBelowCost($this->product, $this->bin, $this->unit, 10);
    app(MarkdownService::class)->applyRule($lot, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
    $writedown = app(NrvWritedownService::class)->propose($lot->refresh());

    app(NrvWritedownService::class)->reject(userWithRole('accountant'), $writedown, 'Stock is still sellable');

    expect($writedown->refresh()->state)->toBe(WriteDownState::Rejected)
        ->and($lot->refresh()->unit_cost_cents)->toBe(900);
});

it('builds a closeout review once a week per warehouse and does not build a second one', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($dated, 20);
    app(LotStagingService::class)->stageNightly($this->owner);

    $service = app(CloseoutReviewService::class);
    $review = $service->generate(Carbon::now(), $this->warehouse);
    $again = $service->generate(Carbon::now(), $this->warehouse);

    expect($review)->toBeInstanceOf(CloseoutReview::class)
        ->and($review->number)->toStartWith('COR-')
        ->and($again)->toBeNull()
        ->and(CloseoutReview::query()->count())->toBe(1)
        ->and(CloseoutReviewLine::query()->where('closeout_review_id', $review->getKey())->where('lot_id', $dated->getKey())->exists())->toBeTrue();
});

it('records a markdown decision on a review line and applies it through the markdown service', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($dated, 20);
    app(LotStagingService::class)->stageNightly($this->owner);
    $review = app(CloseoutReviewService::class)->generate(Carbon::now(), $this->warehouse);
    $line = $review->lines()->where('lot_id', $dated->getKey())->firstOrFail();

    $manager = userWithRole('manager');
    $chosen = app(CloseoutReviewService::class)->choose($manager, $line, CloseoutAction::Markdown, 25.0);
    app(CloseoutReviewService::class)->apply($manager, $chosen);

    expect($line->refresh()->chosen_action)->toBe(CloseoutAction::Markdown)
        ->and(LotMarkdown::query()->where('closeout_review_line_id', $line->getKey())->exists())->toBeTrue();
});

it('lets only a user with decide_closeout_review decide, and completes a review once', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($dated, 20);
    app(LotStagingService::class)->stageNightly($this->owner);
    $review = app(CloseoutReviewService::class)->generate(Carbon::now(), $this->warehouse);
    $line = $review->lines()->where('lot_id', $dated->getKey())->firstOrFail();

    expect(fn () => app(CloseoutReviewService::class)->choose(icUser('accountant'), $line, CloseoutAction::KeepPrice))
        ->toThrow(AuthorizationException::class);

    $manager = userWithRole('manager');
    app(CloseoutReviewService::class)->choose($manager, $line, CloseoutAction::KeepPrice);
    app(CloseoutReviewService::class)->complete($manager, $review);
    $review->refresh();

    expect($review->state)->toBe(CloseoutReview::STATE_COMPLETED)
        ->and($review->reviewed_by)->toBe($manager->getKey());

    expect(fn () => app(CloseoutReviewService::class)->complete($manager, $review))->toThrow(ExpiryCloseoutException::class);
});

it('refuses to choose an action for a line that already has a decision', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($dated, 20);
    app(LotStagingService::class)->stageNightly($this->owner);
    $review = app(CloseoutReviewService::class)->generate(Carbon::now(), $this->warehouse);
    $line = $review->lines()->where('lot_id', $dated->getKey())->firstOrFail();
    $manager = userWithRole('manager');

    app(CloseoutReviewService::class)->apply($manager, app(CloseoutReviewService::class)->choose($manager, $line, CloseoutAction::Donate, null, null, [], 'Food bank'));

    expect(fn () => app(CloseoutReviewService::class)->choose($manager, $line->refresh(), CloseoutAction::Destroy))
        ->toThrow(ExpiryCloseoutException::class);
});

it('creates a donation disposal draft when the donate action is applied, with no stock movement until it is posted', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($dated, 20);
    app(LotStagingService::class)->stageNightly($this->owner);
    $review = app(CloseoutReviewService::class)->generate(Carbon::now(), $this->warehouse);
    $line = $review->lines()->where('lot_id', $dated->getKey())->firstOrFail();
    $manager = userWithRole('manager');

    $chosen = app(CloseoutReviewService::class)->choose($manager, $line, CloseoutAction::Donate, null, null, [], 'Local food bank');
    $applied = app(CloseoutReviewService::class)->apply($manager, $chosen);

    expect($applied->result_type)->toBe((new Disposal)->getMorphClass())
        ->and(onHandAt($this->bin, $dated))->toBe(10.0);
});
