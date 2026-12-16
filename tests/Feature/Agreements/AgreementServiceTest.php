<?php

use App\Enums\AgreementStatus;
use App\Jobs\RefreshAgreementStatuses;
use App\Models\Brand;
use App\Models\DistributionAgreement;
use App\Models\Product;
use App\Services\Agreements\AgreementService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->agreements = app(AgreementService::class);
});

it('moves an agreement to Expiring inside its alert window and alerts managers', function () {
    userWithRole('manager');
    $agreement = DistributionAgreement::factory()->create([
        'status' => AgreementStatus::Active,
        'starts_on' => now()->subYear(),
        'ends_on' => now()->addDays(30),
        'alert_days_before_end' => 60,
    ]);
    $alertsBefore = DB::table('notifications')->count();

    $changed = $this->agreements->refreshStatuses();

    expect($changed)->toBe(1)
        ->and($agreement->refresh()->status)->toBe(AgreementStatus::Expiring)
        ->and(DB::table('notifications')->count())->toBeGreaterThan($alertsBefore);
});

it('moves an agreement past its end date to Expired', function () {
    $agreement = DistributionAgreement::factory()->create([
        'status' => AgreementStatus::Expiring,
        'starts_on' => now()->subYear(),
        'ends_on' => now()->subDay(),
    ]);

    $this->agreements->refreshStatuses();

    expect($agreement->refresh()->status)->toBe(AgreementStatus::Expired);
});

it('leaves drafts and agreements far from their end date alone', function () {
    $draft = DistributionAgreement::factory()->draft()->create(['ends_on' => now()->subDay()]);
    $long = DistributionAgreement::factory()->create([
        'status' => AgreementStatus::Active,
        'starts_on' => now()->subYear(),
        'ends_on' => now()->addYear(),
        'alert_days_before_end' => 60,
    ]);

    $this->agreements->refreshStatuses(CarbonImmutable::now());

    expect($draft->refresh()->status)->toBe(AgreementStatus::Draft)
        ->and($long->refresh()->status)->toBe(AgreementStatus::Active);
});

it('runs from the daily job', function () {
    $agreement = DistributionAgreement::factory()->create([
        'status' => AgreementStatus::Active,
        'starts_on' => now()->subYear(),
        'ends_on' => now()->subDay(),
    ]);

    (new RefreshAgreementStatuses)->handle($this->agreements);

    expect($agreement->refresh()->status)->toBe(AgreementStatus::Expired);
});

it('reports a product covered only by expired agreements as expired', function () {
    $product = Product::factory()->create();
    $agreement = DistributionAgreement::factory()->expired()->create();
    $agreement->products()->attach($product);

    expect($this->agreements->agreementStatusFor($product))->toBe(AgreementStatus::Expired);
});

it('reports the best coverage when several agreements name the product', function () {
    $product = Product::factory()->create();
    DistributionAgreement::factory()->expired()->create()->products()->attach($product);
    DistributionAgreement::factory()->create(['status' => AgreementStatus::Active])->products()->attach($product);

    expect($this->agreements->agreementStatusFor($product))->toBe(AgreementStatus::Active);
});

it('counts a brand agreement toward the products of that brand', function () {
    $brand = Brand::factory()->create();
    $product = Product::factory()->create(['brand_id' => $brand->getKey()]);
    $agreement = DistributionAgreement::factory()->expired()->create();
    $agreement->brands()->attach($brand);

    expect($this->agreements->agreementStatusFor($product))->toBe(AgreementStatus::Expired);
});

it('ignores drafts and returns null when no agreement covers the product', function () {
    $product = Product::factory()->create();
    DistributionAgreement::factory()->draft()->create()->products()->attach($product);

    expect($this->agreements->agreementStatusFor($product))->toBeNull();
});
