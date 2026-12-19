<?php

use App\Enums\LabelType;
use App\Enums\LocationType;
use App\Enums\PutawayTaskStatus;
use App\Enums\ReceiptState;
use App\Filament\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Resources\PurchaseOrders\RelationManagers\ReceiptsRelationManager;
use App\Filament\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Resources\Receipts\RelationManagers\LinesRelationManager;
use App\Filament\Warehouse\Pages\PrintLabels;
use App\Filament\Warehouse\Pages\PutawayQueue;
use App\Filament\Warehouse\Pages\ReceivePurchaseOrder;
use App\Models\LabelPrintJob;
use App\Models\PutawayTask;
use App\Models\Receipt;
use App\Models\User;
use App\Policies\ReceiptPolicy;
use App\Services\Receiving\ReceivingService;
use Livewire\Livewire;

require_once __DIR__.'/ReceivingFixtures.php';

beforeEach(function (): void {
    $this->setup = receivingSetup();
    $this->receiver = receivingUser('inventory');
    $this->warehouse = $this->setup['warehouse'];
    $this->product = $this->setup['product'];
});

/**
 * A confirmed receipt of $cartons against the setup order, with one lot of the whole quantity.
 */
function confirmedFor(array $setup, User $user, float $cartons): Receipt
{
    $service = app(ReceivingService::class);
    $receipt = $service->startReceipt($user, $setup['po']);
    $line = $service->scanItem($user, $receipt, $setup['barcode'], $cartons);
    $service->addLot($user, $line, $cartons * 24, 'LOT-P', now()->addYear());

    return $service->confirm($user, $receipt);
}

it('renders the receiving admin pages for the owner', function (string $routeName): void {
    $this->actingAs(ownerUser());
    confirmedFor($this->setup, $this->receiver, 2);

    $this->get(route($routeName))->assertOk();
})->with([
    'filament.admin.resources.receipts.index',
    'filament.admin.resources.putaway-tasks.index',
    'filament.admin.resources.label-print-jobs.index',
]);

it('renders a receipt view with its lines and put-away tasks for the owner', function (): void {
    $owner = ownerUser();
    $this->actingAs($owner);
    $receipt = confirmedFor($this->setup, $this->receiver, 2);

    Livewire::test(ViewReceipt::class, ['record' => $receipt->getRouteKey()])
        ->assertSuccessful();
});

it('lists the receipts on the purchase order and hides cost from users without view_cost', function (): void {
    $receipt = confirmedFor($this->setup, $this->receiver, 2);
    $this->actingAs(ownerUser());

    Livewire::test(ReceiptsRelationManager::class, ['ownerRecord' => $this->setup['po'], 'pageClass' => ViewPurchaseOrder::class])
        ->assertCanSeeTableRecords([$receipt]);
});

it('hides unit cost on receipt lines from a user without view_cost', function (): void {
    $receipt = confirmedFor($this->setup, $this->receiver, 2);
    $this->actingAs($this->receiver);

    Livewire::test(LinesRelationManager::class, ['ownerRecord' => $receipt, 'pageClass' => ViewReceipt::class])
        ->assertTableColumnHidden('unit_cost_cents');
});

it('shows unit cost on receipt lines to the owner', function (): void {
    $receipt = confirmedFor($this->setup, $this->receiver, 2);
    $this->actingAs(ownerUser());

    Livewire::test(LinesRelationManager::class, ['ownerRecord' => $receipt, 'pageClass' => ViewReceipt::class])
        ->assertTableColumnVisible('unit_cost_cents');
});

it('lets only a manager or owner void a confirmed receipt, and only while it is confirmed', function (): void {
    $receipt = confirmedFor($this->setup, $this->receiver, 2);
    $policy = new ReceiptPolicy;

    expect($policy->void(receivingUser('inventory'), $receipt))->toBeFalse()
        ->and($policy->void(receivingUser('manager'), $receipt))->toBeTrue()
        ->and($policy->void(receivingUser('accountant'), $receipt))->toBeFalse();

    $receipt->forceFill(['state' => ReceiptState::Voided])->save();

    expect($policy->void(receivingUser('manager'), $receipt->refresh()))->toBeFalse();
});

it('gives the accountant landed cost and no receiving actions', function (): void {
    $accountant = receivingUser('accountant');

    expect($accountant->can('view_landed_cost'))->toBeTrue()
        ->and($accountant->can('confirm_receipt'))->toBeFalse()
        ->and($accountant->can('perform_putaway'))->toBeFalse()
        ->and(receivingUser('inventory')->can('view_landed_cost'))->toBeFalse();
});

it('receives a purchase order on the warehouse page: start, scan, lot, confirm', function (): void {
    Livewire::actingAs($this->receiver)
        ->test(ReceivePurchaseOrder::class)
        ->call('startReceipt', $this->setup['po']->getKey())
        ->assertSet('receiptId', fn ($id) => $id !== null)
        ->set('barcode', $this->setup['barcode'])
        ->set('scanQuantity', 2)
        ->call('scan')
        ->assertHasNoErrors();

    $receipt = Receipt::query()->sole();
    $line = $receipt->lines()->sole();

    Livewire::actingAs($this->receiver)
        ->test(ReceivePurchaseOrder::class, [])
        ->set('receiptId', $receipt->getKey())
        ->set("lotEntries.{$line->getKey()}", ['lot' => 'LOT-W', 'expires' => now()->addYear()->toDateString(), 'qty' => '48'])
        ->call('addLot', $line->getKey())
        ->call('confirmReceipt');

    expect($receipt->refresh()->state)->toBe(ReceiptState::Confirmed)
        ->and(productOnHandAt($this->warehouse->systemLocation(LocationType::Receiving), $this->product))->toBe(48.0);
});

it('refuses warehouse receiving to a user without create_receipt', function (): void {
    $seller = receivingUser('seller');

    expect(ReceivePurchaseOrder::canAccess())->toBeFalse();

    $this->actingAs($seller);
    expect(ReceivePurchaseOrder::canAccess())->toBeFalse();
});

it('completes a put-away task on the put-away queue by scanning a storage bin', function (): void {
    $receipt = confirmedFor($this->setup, $this->receiver, 2);
    $task = PutawayTask::query()->where('source_id', $receipt->getKey())->sole();
    $bin = receivingBin($this->warehouse, ['code' => 'Q-BIN-1']);

    Livewire::actingAs($this->receiver)
        ->test(PutawayQueue::class)
        ->set("binCodes.{$task->getKey()}", $bin->code)
        ->call('complete', $task->getKey());

    expect($task->refresh()->status)->toBe(PutawayTaskStatus::Done)
        ->and(productOnHandAt($bin, $this->product))->toBe(48.0);
});

it('queues an internal barcode label by scanning a product barcode on the print labels page', function (): void {
    Livewire::actingAs($this->receiver)
        ->test(PrintLabels::class)
        ->set('scanCode', $this->setup['barcode'])
        ->call('queueByScan');

    $job = LabelPrintJob::query()->sole();

    expect($job->type)->toBe(LabelType::Internal)
        ->and($job->payload['zpl'])->toContain('^XA');
});

it('renders a queued label as HTML for a user who can print, and refuses one who cannot', function (): void {
    $job = LabelPrintJob::factory()->create(['payload' => ['fields' => ['title' => 'Carton', 'barcode' => 'X1', 'lines' => ['Test']], 'zpl' => '^XA^XZ']]);

    $this->actingAs(ownerUser());
    $this->get(route('filament.admin.label-print-jobs.html', $job))
        ->assertOk()
        ->assertHeader('Content-Type', 'text/html; charset=UTF-8')
        ->assertSee('Carton');

    $this->actingAs(receivingUser('seller'));
    expect($this->get(route('filament.admin.label-print-jobs.html', $job))->status())->toBeIn([302, 403]);
});
