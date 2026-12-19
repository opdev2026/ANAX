<?php

use App\Enums\LocationType;
use App\Enums\PutawayTaskStatus;
use App\Models\Location;
use App\Models\PutawayTask;
use App\Services\Receiving\ReceivingException;
use App\Services\Warehouse\PutawayService;

require_once __DIR__.'/../Receiving/ReceivingFixtures.php';
require_once __DIR__.'/InventoryControlFixtures.php';

use App\Models\Receipt;
use App\Models\User;
use App\Services\Receiving\ReceivingService;

beforeEach(function (): void {
    icReferenceData();

    $this->setup = receivingSetup(['min_shelf_life_days' => null]);
    $this->receiver = receivingUser('inventory');
    $this->warehouse = $this->setup['warehouse'];
    $this->product = $this->setup['product'];
});

/**
 * Confirms a receipt of the setup order through the receiving service, which creates the put-away tasks.
 */
function confirmedReceiptFor(array $setup, User $user, float $cartons): Receipt
{
    $service = app(ReceivingService::class);
    $receipt = $service->startReceipt($user, $setup['po']);
    $line = $service->scanItem($user, $receipt, $setup['barcode'], $cartons);
    $service->addLot($user, $line, $cartons * 24, 'LOT-P', now()->addYear());

    return $service->confirm($user, $receipt);
}

it('refuses a Phase 06 put-away into a bin that a count has frozen, and leaves the task open', function (): void {
    $receipt = confirmedReceiptFor($this->setup, $this->receiver, 2);
    $task = PutawayTask::query()->where('source_id', $receipt->getKey())->sole();
    $bin = receivingBin($this->warehouse, ['code' => 'FROZEN-PUT-1', 'type' => LocationType::Storage]);
    Location::query()->whereKey($bin->getKey())->update(['is_frozen' => true]);

    expect(fn () => app(PutawayService::class)->complete($this->receiver, $task, $bin->code))
        ->toThrow(ReceivingException::class, 'it is frozen for counting');

    expect($task->refresh()->status)->not->toBe(PutawayTaskStatus::Done)
        ->and(productOnHandAt($bin, $this->product))->toBe(0.0);
});
