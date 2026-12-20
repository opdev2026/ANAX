<?php

use App\Enums\LotStage;
use App\Enums\MarkdownTrigger;
use App\Enums\PriceListType;
use App\Events\CloseoutMarkdownApplied;
use App\Jobs\ApplyMarkdownRules;
use App\Models\Lot;
use App\Models\LotMarkdown;
use App\Models\MarkdownRule;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductUnit;
use App\Services\Expiry\LotStagingService;
use App\Services\Pricing\MarkdownService;
use App\Services\Pricing\PriceResolver;
use App\Support\Scheduling\SystemActor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/ExpiryCloseoutFixtures.php';

/*
| Days-to-expiry markdowns: the rule ladder (20% at 90 days, 40% plus closeout at 30), the price the resolver sees, the
| nightly job's idempotency and the closeout deal scope.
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

    $this->rule90 = MarkdownRule::query()->where('name', 'Expiry 90 days: 20% off')->firstOrFail();
    $this->rule30 = MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail();
});

it('ships default markdown rules: 20% at 90 days, and 40% at 30 days with a closeout move', function (): void {
    expect((float) $this->rule90->discount_percent)->toBe(20.0)
        ->and($this->rule90->threshold_days)->toBe(90)
        ->and($this->rule90->move_to_closeout)->toBeFalse()
        ->and((float) $this->rule30->discount_percent)->toBe(40.0)
        ->and($this->rule30->threshold_days)->toBe(30)
        ->and($this->rule30->move_to_closeout)->toBeTrue()
        ->and($this->rule90->trigger)->toBe(MarkdownTrigger::DaysToExpiry);
});

it('applies the 20% markdown at 90 days left and the resolver then prices the lot at 800 cents', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 90);

    $markdown = app(MarkdownService::class)->applyRule($lot, $this->rule90, $this->owner);

    expect($markdown)->toBeInstanceOf(LotMarkdown::class)
        ->and($markdown->new_price_cents)->toBe(800)
        ->and($markdown->previous_price_cents)->toBe(1000);

    $quote = app(PriceResolver::class)->resolve($this->product, $this->unit, 1, null, PriceListType::Retail, Carbon::now(), null, $lot->refresh());

    expect($quote->unitPriceCents)->toBe(800)
        ->and($quote->source)->toBe('markdown');
});

it('moves the lot to closeout at 30 days left with a 40% markdown and sets it sold as is', function (): void {
    Event::fake([CloseoutMarkdownApplied::class]);
    $lot = ecDatedLot($this->product, $this->bin, 10, 30);

    app(MarkdownService::class)->applyRule($lot, $this->rule30, $this->owner);

    $lot->refresh();

    expect($lot->stage)->toBe(LotStage::Closeout)
        ->and($lot->is_sold_as_is)->toBeTrue()
        ->and($lot->effectiveBasePriceCents())->toBe(600);

    Event::assertDispatched(CloseoutMarkdownApplied::class, fn (CloseoutMarkdownApplied $event): bool => $event->lot->is($lot));
});

it('closes the earlier markdown when a deeper one takes over, keeping one row in force', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 90);
    $markdowns = app(MarkdownService::class);

    $markdowns->applyRule($lot, $this->rule90, $this->owner);
    ecSetDaysLeft($lot, 30);
    $markdowns->applyRule($lot->refresh(), $this->rule30, $this->owner);

    expect(LotMarkdown::query()->where('lot_id', $lot->getKey())->whereNull('effective_to')->count())->toBe(1)
        ->and(LotMarkdown::query()->where('lot_id', $lot->getKey())->count())->toBe(2);
});

it('does not apply the same rule and price twice', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 90);
    $markdowns = app(MarkdownService::class);

    expect($markdowns->applyRule($lot, $this->rule90, $this->owner))->not->toBeNull()
        ->and($markdowns->applyRule($lot->refresh(), $this->rule90, $this->owner))->toBeNull()
        ->and(LotMarkdown::query()->where('lot_id', $lot->getKey())->count())->toBe(1);
});

it('lets a product rule beat the global ladder, and the nightly job gives the same result twice', function (): void {
    $productRule = MarkdownRule::query()->create([
        'name' => 'Product override',
        'product_id' => $this->product->getKey(),
        'trigger' => MarkdownTrigger::DaysToExpiry,
        'threshold_days' => 90,
        'discount_percent' => 15,
        'move_to_closeout' => false,
        'is_active' => true,
    ]);
    $lot = ecDatedLot($this->product, $this->bin, 10, 85);

    (new ApplyMarkdownRules)->handle(app(MarkdownService::class));
    (new ApplyMarkdownRules)->handle(app(MarkdownService::class));

    $applied = LotMarkdown::query()->where('lot_id', $lot->getKey())->get();

    expect($applied)->toHaveCount(1)
        ->and($applied->first()->markdown_rule_id)->toBe($productRule->getKey())
        ->and($applied->first()->new_price_cents)->toBe(850);
});

it('restages before the markdown job so a lot past 30 days is closeout when it is priced', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 25);

    app(LotStagingService::class)->stageNightly(SystemActor::user());
    (new ApplyMarkdownRules)->handle(app(MarkdownService::class));

    expect($lot->refresh()->stage)->toBe(LotStage::Closeout)
        ->and($lot->effectiveBasePriceCents())->toBe(600);
});

it('lists the closeout deals: sold as is, closeout price set, stock in hand, and product on the web', function (): void {
    $deal = ecDatedLot($this->product, $this->bin, 10, 20);
    $deal->forceFill(['stage' => LotStage::Closeout, 'is_sold_as_is' => true, 'closeout_price_cents' => 300])->save();

    $notOnWeb = ecDatedProduct(['is_web_enabled' => false]);
    $hidden = ecDatedLot($notOnWeb, $this->bin, 5, 20);
    $hidden->forceFill(['stage' => LotStage::Closeout, 'is_sold_as_is' => true, 'closeout_price_cents' => 300])->save();

    $ids = Lot::query()->closeoutDeals()->pluck('id')->all();

    expect($ids)->toContain($deal->getKey())
        ->and($ids)->not->toContain($hidden->getKey());
});

it('refuses a manual markdown from a user without apply_lot_markdown', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 60);

    expect(fn () => app(MarkdownService::class)->applyManual(icUser('inventory'), $lot, 10.0))
        ->toThrow(AuthorizationException::class);
});
