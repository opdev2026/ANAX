<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\PriceAdjustmentMode;
use App\Enums\PriceApprovalStatus;
use App\Enums\PriceListType;
use App\Models\ApprovalRequest;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Services\Approvals\ApprovalService;
use App\Services\Pricing\PriceResolver;
use App\Services\Pricing\PriceService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

beforeEach(function () {
    $this->prices = app(PriceService::class);
    $this->retail = PriceList::factory()->retail()->create();
    $this->product = Product::factory()->withCost(500)->create();
    $this->piece = ProductUnit::factory()->piece()->create(['product_id' => $this->product->getKey()]);
});

it('closes the previous open row when a new price is set', function () {
    $first = $this->prices->setPrice($this->retail, $this->product, $this->piece, 800, Carbon::parse('2026-01-01'));
    $second = $this->prices->setPrice($this->retail, $this->product, $this->piece, 900, Carbon::parse('2026-06-01'));

    expect($first->refresh()->effective_to->toDateString())->toBe('2026-05-31')
        ->and($second->effective_to)->toBeNull()
        ->and($second->approval_status)->toBe(PriceApprovalStatus::Approved);
});

it('holds a price below cost as pending until the owner approves it', function () {
    $owner = ownerUser();
    $requester = userWithRole('manager');

    $item = $this->prices->setPrice($this->retail, $this->product, $this->piece, 300, Carbon::parse('2026-01-01'), actor: $requester);

    expect($item->approval_status)->toBe(PriceApprovalStatus::Pending);

    $request = ApprovalRequest::query()->where('approvable_type', PriceListItem::class)->where('approvable_id', $item->getKey())->sole();
    expect($request->rule_key)->toBe(ApprovalRuleKey::PriceBelowCost);

    app(ApprovalService::class)->approve($request, $owner);

    expect($item->refresh()->approval_status)->toBe(PriceApprovalStatus::Approved);
});

it('keeps a rejected below-cost price out of resolution', function () {
    $owner = ownerUser();
    $item = $this->prices->setPrice($this->retail, $this->product, $this->piece, 300, Carbon::parse('2026-01-01'), actor: userWithRole('manager'));

    $request = ApprovalRequest::query()->where('approvable_id', $item->getKey())->sole();
    app(ApprovalService::class)->reject($request, $owner, 'Too low');

    expect($item->refresh()->approval_status)->toBe(PriceApprovalStatus::Rejected);

    $quote = app(PriceResolver::class)->resolve($this->product, $this->piece, 1, null, PriceListType::Retail, Carbon::parse('2026-02-01'));

    expect($quote->found())->toBeFalse();
});

it('refuses a below-cost price without an actor to request its approval', function () {
    $this->prices->setPrice($this->retail, $this->product, $this->piece, 300, Carbon::parse('2026-01-01'));
})->throws(InvalidArgumentException::class);

it('applies the largest quantity break the quantity reaches', function () {
    $item = $this->prices->setPrice($this->retail, $this->product, $this->piece, 1000, Carbon::parse('2026-01-01'), [
        ['min_qty' => 10, 'price_cents' => 900],
        ['min_qty' => 50, 'price_cents' => 800],
    ]);

    $resolver = app(PriceResolver::class);

    expect($resolver->resolve($this->product, $this->piece, 5, null, PriceListType::Retail, Carbon::parse('2026-02-01'))->unitPriceCents)->toBe(1000)
        ->and($resolver->resolve($this->product, $this->piece, 12, null, PriceListType::Retail, Carbon::parse('2026-02-01'))->unitPriceCents)->toBe(900)
        ->and($resolver->resolve($this->product, $this->piece, 60, null, PriceListType::Retail, Carbon::parse('2026-02-01'))->unitPriceCents)->toBe(800)
        ->and($item->breaks)->toHaveCount(2);
});

it('respects effective dates when resolving', function () {
    $this->prices->setPrice($this->retail, $this->product, $this->piece, 800, Carbon::parse('2026-01-01'));
    $this->prices->setPrice($this->retail, $this->product, $this->piece, 900, Carbon::parse('2026-06-01'));

    $resolver = app(PriceResolver::class);

    expect($resolver->resolve($this->product, $this->piece, 1, null, PriceListType::Retail, Carbon::parse('2026-03-15'))->unitPriceCents)->toBe(800)
        ->and($resolver->resolve($this->product, $this->piece, 1, null, PriceListType::Retail, Carbon::parse('2026-07-01'))->unitPriceCents)->toBe(900)
        ->and($resolver->resolve($this->product, $this->piece, 1, null, PriceListType::Retail, Carbon::parse('2025-12-31'))->found())->toBeFalse();
});

it('resolves customer list over channel list over parent list', function () {
    $parent = PriceList::factory()->retail()->create(['name' => 'Retail parent']);
    $channel = PriceList::factory()->online()->withParent($parent)->create();
    $customer = Customer::factory()->create();
    $customerList = PriceList::factory()->forCustomer($customer->getKey())->withParent($channel)->create();
    $date = Carbon::parse('2026-02-01');

    $this->prices->setPrice($parent, $this->product, $this->piece, 1000, Carbon::parse('2026-01-01'));
    $resolver = app(PriceResolver::class);

    expect($resolver->resolve($this->product, $this->piece, 1, null, PriceListType::Online, $date)->source)->toBe('parent')
        ->and($resolver->resolve($this->product, $this->piece, 1, null, PriceListType::Online, $date)->unitPriceCents)->toBe(1000);

    $this->prices->setPrice($channel, $this->product, $this->piece, 900, Carbon::parse('2026-01-01'));
    expect($resolver->resolve($this->product, $this->piece, 1, null, PriceListType::Online, $date)->source)->toBe('channel');

    $this->prices->setPrice($customerList, $this->product, $this->piece, 850, Carbon::parse('2026-01-01'));
    $quote = $resolver->resolve($this->product, $this->piece, 1, $customer->getKey(), PriceListType::Online, $date);

    expect($quote->source)->toBe('customer')
        ->and($quote->unitPriceCents)->toBe(850);
});

it('bulk adjusts prices by percent and by a fixed amount', function () {
    $item = $this->prices->setPrice($this->retail, $this->product, $this->piece, 1000, Carbon::parse('2026-01-01'));

    $this->prices->adjustItems(
        new Collection([$item]),
        PriceAdjustmentMode::Percent,
        10,
        Carbon::parse('2026-03-01'),
        ownerUser(),
    );

    $adjusted = PriceListItem::query()->where('price_list_id', $this->retail->getKey())->whereNull('effective_to')->sole();
    expect($adjusted->price_cents)->toBe(1100);

    $this->prices->adjustItems(new Collection([$adjusted]), PriceAdjustmentMode::Fixed, -200, Carbon::parse('2026-04-01'), ownerUser());

    expect(PriceListItem::query()->where('price_list_id', $this->retail->getKey())->whereNull('effective_to')->sole()->price_cents)->toBe(900);
});

describe('a below-cost change to an existing price', function () {
    beforeEach(function () {
        $this->current = $this->prices->setPrice($this->retail, $this->product, $this->piece, 800, Carbon::parse('2026-01-01'));
        $this->pending = $this->prices->setPrice($this->retail, $this->product, $this->piece, 300, Carbon::parse('2026-03-01'), actor: userWithRole('manager'));
        $this->request = ApprovalRequest::query()->where('approvable_id', $this->pending->getKey())->sole();
        $this->resolve = fn () => app(PriceResolver::class)->resolve($this->product, $this->piece, 1, null, PriceListType::Retail, Carbon::parse('2026-04-01'))->unitPriceCents;
    });

    it('keeps the current price in force while the change waits for approval', function () {
        expect($this->current->refresh()->effective_to)->toBeNull()
            ->and(($this->resolve)())->toBe(800);
    });

    it('replaces the current price once approved', function () {
        app(ApprovalService::class)->approve($this->request, ownerUser());

        expect($this->current->refresh()->effective_to->toDateString())->toBe('2026-02-28')
            ->and(($this->resolve)())->toBe(300);
    });

    it('leaves the current price untouched when rejected', function () {
        app(ApprovalService::class)->reject($this->request, ownerUser(), 'Too low');

        expect($this->current->refresh()->effective_to)->toBeNull()
            ->and(($this->resolve)())->toBe(800);
    });
});
