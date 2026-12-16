<?php

use App\Enums\VendorStatus;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Vendor;
use App\Models\VendorProduct;
use App\Services\Vendors\VendorCostService;
use App\Services\Vendors\VendorException;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;

beforeEach(function () {
    $this->costs = app(VendorCostService::class);
    $this->vendor = Vendor::factory()->create(['status' => VendorStatus::Active]);
    $this->product = Product::factory()->withUnits()->create();
    $this->unit = ProductUnit::query()->where('product_id', $this->product->getKey())->firstOrFail();
    $this->manager = userWithRole('manager');
});

it('closes the previous effective cost and keeps it in the history', function () {
    $first = $this->costs->setCost($this->manager, $this->vendor, $this->product, $this->unit, 1000, CarbonImmutable::parse('2026-01-01'));
    $second = $this->costs->setCost($this->manager, $this->vendor, $this->product, $this->unit, 1200, CarbonImmutable::parse('2026-04-01'));

    expect($first->refresh()->effective_to->toDateString())->toBe('2026-03-31')
        ->and($second->effective_to)->toBeNull()
        ->and(VendorProduct::query()->where('vendor_id', $this->vendor->getKey())->count())->toBe(2)
        ->and(VendorProduct::query()->effectiveOn(CarbonImmutable::parse('2026-02-15'))->value('cost_cents'))->toBe(1000)
        ->and(VendorProduct::query()->effectiveOn(CarbonImmutable::parse('2026-05-15'))->value('cost_cents'))->toBe(1200);
});

it('updates the product last cost per base unit from the preferred vendor cost', function () {
    $this->costs->setCost($this->manager, $this->vendor, $this->product, $this->unit, 1200, CarbonImmutable::parse('2026-01-01'), ['is_preferred' => true]);

    expect($this->product->refresh()->last_cost_cents)->toBe((int) round(1200 / (float) $this->unit->factor));
});

it('leaves the product last cost alone for a non-preferred vendor', function () {
    $before = $this->product->last_cost_cents;

    $this->costs->setCost($this->manager, $this->vendor, $this->product, $this->unit, 999, CarbonImmutable::parse('2026-01-01'));

    expect($this->product->refresh()->last_cost_cents)->toBe($before);
});

it('stores price breaks with the new cost row', function () {
    $row = $this->costs->setCost($this->manager, $this->vendor, $this->product, $this->unit, 1000, CarbonImmutable::parse('2026-01-01'), [], [
        ['min_qty' => 10, 'cost_cents' => 950],
        ['min_qty' => 50, 'cost_cents' => 900],
    ]);

    expect($row->breaks()->count())->toBe(2);
});

it('refuses a new cost that does not take effect after the current one', function () {
    $this->costs->setCost($this->manager, $this->vendor, $this->product, $this->unit, 1000, CarbonImmutable::parse('2026-03-01'));

    $this->costs->setCost($this->manager, $this->vendor, $this->product, $this->unit, 900, CarbonImmutable::parse('2026-02-01'));
})->throws(VendorException::class);

it('refuses a unit that belongs to another product', function () {
    $other = Product::factory()->withUnits()->create();
    $otherUnit = ProductUnit::query()->where('product_id', $other->getKey())->firstOrFail();

    $this->costs->setCost($this->manager, $this->vendor, $this->product, $otherUnit, 1000, CarbonImmutable::parse('2026-01-01'));
})->throws(VendorException::class);

it('lets only roles with set_vendor_cost change costs', function () {
    $this->costs->setCost(userWithRole('inventory'), $this->vendor, $this->product, $this->unit, 1000, CarbonImmutable::parse('2026-01-01'));
})->throws(AuthorizationException::class);
