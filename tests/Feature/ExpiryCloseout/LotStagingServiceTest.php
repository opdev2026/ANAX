<?php

use App\Enums\LotStage;
use App\Enums\MovementType;
use App\Enums\StockStatus;
use App\Events\LotExpired;
use App\Events\LotReservationsReleased;
use App\Events\LotStageChanged;
use App\Models\Customer;
use App\Models\Lot;
use App\Models\LotStageHistory;
use App\Models\StockReservation;
use App\Services\Expiry\LotStagingService;
use App\Services\Inventory\InventoryService;
use App\Services\Inventory\ReservationService;
use App\Settings\InventorySettings;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

require_once __DIR__.'/ExpiryCloseoutFixtures.php';

/*
| Phase 08 nightly staging: thresholds, stage history, expiry consequences (reservations, EXP move), frozen bins and the
| expiry correction path.
*/

beforeEach(function (): void {
    ecReferenceData();

    $this->owner = ownerUser();
    $this->actingAs($this->owner);

    $this->warehouse = ecWarehouse();
    $this->bin = icBin($this->warehouse);
    $this->product = ecDatedProduct();
});

it('stages a lot Available, ShortDated, Closeout and Expired as its days to expiry fall to the global thresholds', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 120);
    $staging = app(LotStagingService::class);

    $staging->stageNightly($this->owner);
    expect($lot->refresh()->stage)->toBe(LotStage::Available);

    ecSetDaysLeft($lot, 80);
    $staging->stageNightly($this->owner);
    expect($lot->refresh()->stage)->toBe(LotStage::ShortDated);

    ecSetDaysLeft($lot, 20);
    $staging->stageNightly($this->owner);
    expect($lot->refresh()->stage)->toBe(LotStage::Closeout);

    ecSetDaysLeft($lot, -1);
    $staging->stageNightly($this->owner);
    expect($lot->refresh()->stage)->toBe(LotStage::Expired);

    expect(LotStageHistory::query()->where('lot_id', $lot->getKey())->orderBy('id')->get()
        ->map(fn (LotStageHistory $row): string => $row->from_stage->value.'>'.$row->to_stage->value)
        ->all())->toBe(['available>short_dated', 'short_dated>closeout', 'closeout>expired']);
});

it('uses the category thresholds in place of the global defaults', function (): void {
    $category = ecCategory(shortDatedDays: 10, closeoutDays: 5);
    $product = ecDatedProduct(['category_id' => $category->getKey()]);
    $lot = ecDatedLot($product, $this->bin, 4, 60);

    app(LotStagingService::class)->stageNightly($this->owner);
    expect($lot->refresh()->stage)->toBe(LotStage::Available);

    ecSetDaysLeft($lot, 8);
    app(LotStagingService::class)->stageNightly($this->owner);
    expect($lot->refresh()->stage)->toBe(LotStage::ShortDated);

    ecSetDaysLeft($lot, 4);
    app(LotStagingService::class)->stageNightly($this->owner);
    expect($lot->refresh()->stage)->toBe(LotStage::Closeout);
});

it('keeps the category and global thresholds in InventorySettings editable', function (): void {
    $settings = app(InventorySettings::class);

    expect($settings->short_dated_days_default)->toBe(90)
        ->and($settings->closeout_days_default)->toBe(30)
        ->and($settings->expiry_alert_days)->toBe([90, 60, 30])
        ->and($settings->slow_moving_days)->toBe(60)
        ->and($settings->closeout_review_weekday)->toBe('monday');
});

it('is idempotent: running the nightly staging again on the same day changes nothing', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 20);
    $staging = app(LotStagingService::class);

    $first = $staging->stageNightly($this->owner);
    $historyCount = LotStageHistory::query()->count();
    $second = $staging->stageNightly($this->owner);

    expect($first['staged'])->toBe(1)
        ->and($second['staged'])->toBe(0)
        ->and(LotStageHistory::query()->count())->toBe($historyCount)
        ->and($lot->refresh()->stage)->toBe(LotStage::Closeout);
});

it('keeps a closeout lot in closeout on the nightly run until it expires', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 20);
    app(LotStagingService::class)->stageNightly($this->owner);

    ecSetDaysLeft($lot, 60);
    app(LotStagingService::class)->stageNightly($this->owner);

    expect($lot->refresh()->stage)->toBe(LotStage::Closeout);
});

it('releases reservations on expiry, moves the stock to EXP as Expired and fires the release event', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 20);
    $customer = Customer::factory()->create();
    app(ReservationService::class)->reserve($customer, $this->product, 4, ['user' => $this->owner]);

    Event::fake([LotReservationsReleased::class, LotExpired::class]);
    ecSetDaysLeft($lot, -1);
    app(LotStagingService::class)->stageNightly($this->owner);

    $exp = ecExpLocation($this->warehouse);

    expect(StockReservation::query()->where('lot_id', $lot->getKey())->where('status', StockReservation::STATUS_RELEASED)->count())->toBe(1)
        ->and(onHandAt($exp, $lot, StockStatus::Expired))->toBe(10.0)
        ->and(onHandAt($this->bin, $lot))->toBe(0.0);

    Event::assertDispatched(LotReservationsReleased::class, fn (LotReservationsReleased $event): bool => $event->reason === 'expired'
        && count($event->reservations) === 1
        && $event->reservations[0]['qty'] === 4.0
        && $event->reservations[0]['reservable_type'] === $customer->getMorphClass()
        && (int) $event->reservations[0]['reservable_id'] === (int) $customer->getKey());
    Event::assertDispatched(LotExpired::class, fn (LotExpired $event): bool => $event->lot->is($lot));
});

it('skips a balance in a frozen bin, counts it, and moves it on a later night once the bin is unfrozen', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 20);
    $this->bin->forceFill(['is_frozen' => true])->save();

    ecSetDaysLeft($lot, -1);
    $first = app(LotStagingService::class)->stageNightly($this->owner);

    expect($lot->refresh()->stage)->toBe(LotStage::Expired)
        ->and($first['skipped'])->toBe(1)
        ->and(onHandAt($this->bin, $lot))->toBe(10.0);

    $this->bin->forceFill(['is_frozen' => false])->save();
    app(LotStagingService::class)->stageNightly($this->owner);

    expect(onHandAt($this->bin, $lot))->toBe(0.0)
        ->and(onHandAt(ecExpLocation($this->warehouse), $lot, StockStatus::Expired))->toBe(10.0);
});

it('closes a lot as Depleted once its stock is gone and as WrittenOff when it was expired', function (): void {
    $depletedLot = ecDatedLot($this->product, $this->bin, 5, 60);
    $expiredLot = ecDatedLot($this->product, $this->bin, 3, 60);

    app(InventoryService::class)->issue($this->owner, $depletedLot, $this->bin, 5, ['source' => null]);
    ecSetDaysLeft($expiredLot, -1);
    app(LotStagingService::class)->stageNightly($this->owner);
    expect($expiredLot->refresh()->stage)->toBe(LotStage::Expired);

    app(InventoryService::class)->issue($this->owner, $expiredLot, ecExpLocation($this->warehouse), 3, [
        'status' => StockStatus::Expired,
    ], MovementType::Disposal);
    app(LotStagingService::class)->stageNightly($this->owner);

    expect($depletedLot->refresh()->stage)->toBe(LotStage::Depleted)
        ->and($expiredLot->refresh()->stage)->toBe(LotStage::WrittenOff);
});

it('refuses an expiry correction by a user without correct_lot_expiry', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 120);

    expect(fn () => app(InventoryService::class)->correctLotExpiry(icUser('inventory'), $lot, now()->addDays(10), 'Typo in label'))
        ->toThrow(AuthorizationException::class);

    expect($lot->refresh()->stage)->toBe(LotStage::Available);
});

it('recalculates the stage at once on an expiry correction and logs the change', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 120);
    $manager = userWithRole('manager');

    app(InventoryService::class)->correctLotExpiry($manager, $lot, now()->addDays(10), 'Label misread');

    $history = LotStageHistory::query()->where('lot_id', $lot->getKey())->latest('id')->first();

    expect($lot->refresh()->stage)->toBe(LotStage::Closeout)
        ->and($history->reason)->toBe(LotStageHistory::REASON_EXPIRY_CORRECTION)
        ->and($history->to_stage)->toBe(LotStage::Closeout)
        ->and($lot->condition_notes)->toContain('Label misread');
});

it('fires LotStageChanged with the from and to stages', function (): void {
    Event::fake([LotStageChanged::class]);
    $lot = ecDatedLot($this->product, $this->bin, 10, 20);

    app(LotStagingService::class)->stageNightly($this->owner);

    Event::assertDispatched(LotStageChanged::class, fn (LotStageChanged $event): bool => $event->from === LotStage::Available
        && $event->to === LotStage::Closeout
        && $event->lot->is($lot));
});

it('raises the expiry-approaching alert once per lot and threshold', function (): void {
    ecDatedLot($this->product, $this->bin, 10, 60);
    $staging = app(LotStagingService::class);

    expect($staging->alertApproachingExpiry())->toBe(1)
        ->and($staging->alertApproachingExpiry())->toBe(0);
});

it('gives the expired lot no stock to sell', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($lot, -1);
    app(LotStagingService::class)->stageNightly($this->owner);

    expect(Lot::query()->sellable()->whereKey($lot->getKey())->exists())->toBeFalse();
});

it('notifies managers and inventory through the database when a lot expires', function (): void {
    $manager = userWithRole('manager');
    $lot = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($lot, -1);

    app(LotStagingService::class)->stageNightly($this->owner);

    $notified = DB::table('notifications')
        ->where('notifiable_id', $manager->getKey())
        ->get()
        ->map(fn (object $row): string => (string) json_decode((string) $row->data, true)['title'])
        ->all();

    expect($notified)->toContain('Lot expired');
});
