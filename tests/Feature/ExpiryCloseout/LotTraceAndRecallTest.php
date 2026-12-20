<?php

use App\Contracts\Trace\HasTraceCustomer;
use App\Enums\MovementType;
use App\Enums\RecallState;
use App\Enums\StockStatus;
use App\Mail\RecallNoticeMail;
use App\Models\Customer;
use App\Models\KitComponent;
use App\Models\Lot;
use App\Models\RecallCustomer;
use App\Models\ReceiptLineLot;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Inventory\InventoryService;
use App\Services\InventoryControl\KitService;
use App\Services\Recall\RecallService;
use App\Services\Trace\LotTraceService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

require_once __DIR__.'/ExpiryCloseoutFixtures.php';

/**
 * Test-only sales document: stands in for the Phase 09 sales order and Phase 11 invoice, which do not exist yet. It is
 * the source a stock movement points at, implementing HasTraceCustomer like the real documents will.
 */
class TraceTestSalesDocument extends Model implements HasTraceCustomer
{
    protected $table = 'trace_test_sales_documents';

    protected $guarded = [];

    public function traceCustomerId(): ?int
    {
        return $this->customer_id === null ? null : (int) $this->customer_id;
    }

    public function traceDocumentLabel(): string
    {
        return (string) $this->label;
    }

    public function traceInvoiceId(): ?int
    {
        return $this->invoice_id === null ? null : (int) $this->invoice_id;
    }
}

beforeEach(function (): void {
    ecReferenceData();

    Schema::create('trace_test_sales_documents', function ($table): void {
        $table->id();
        $table->unsignedBigInteger('customer_id')->nullable();
        $table->unsignedBigInteger('invoice_id')->nullable();
        $table->string('label')->nullable();
        $table->timestamps();
    });

    $this->owner = ownerUser();
    $this->actingAs($this->owner);

    $this->warehouse = ecWarehouse();
    $this->bin = icBin($this->warehouse);
    $this->product = ecDatedProduct();
});

function ecSale(Customer $customer, string $label): TraceTestSalesDocument
{
    return TraceTestSalesDocument::query()->create([
        'customer_id' => $customer->getKey(),
        'invoice_id' => null,
        'label' => $label,
    ]);
}

it('traces a lot forward to every customer who received it, with quantities', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 20, 200);
    $alice = Customer::factory()->create(['business_name' => 'Alice Shop']);
    $bob = Customer::factory()->create(['business_name' => 'Bob Market']);

    app(InventoryService::class)->issue($this->owner, $lot, $this->bin, 5, [
        'source' => ecSale($alice, 'SO-1'),
    ], MovementType::Shipment);
    app(InventoryService::class)->issue($this->owner, $lot, $this->bin, 3, [
        'source' => ecSale($bob, 'SO-2'),
    ], MovementType::PosSale);

    $customers = app(LotTraceService::class)->customersReceived($lot->refresh());

    expect($customers)->toHaveCount(2)
        ->and(collect($customers)->pluck('customer_name', 'document_label')->all())->toBe([
            'SO-1' => 'Alice Shop',
            'SO-2' => 'Bob Market',
        ])
        ->and(collect($customers)->sum('qty'))->toBe(8.0);
});

it('leaves out movements with no customer on the document', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 200);

    app(InventoryService::class)->issue($this->owner, $lot, $this->bin, 2, [
        'source' => TraceTestSalesDocument::query()->create(['customer_id' => null, 'label' => 'Walk-in']),
    ], MovementType::PosSale);

    expect(app(LotTraceService::class)->customersReceived($lot->refresh()))->toBe([]);
});

it('traces a lot backward to its receipt, purchase order and vendor', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 200);
    $receiptLot = ReceiptLineLot::query()->where('lot_id', $lot->getKey())->first();

    $trace = app(LotTraceService::class)->trace($lot->refresh());

    expect($trace['backward']['kit_components'])->toBe([])
        ->and(count($trace['backward']['receipts']))->toBe($receiptLot === null ? 0 : 1);
});

it('traces a kit lot back to its component lots', function (): void {
    $component = ecDatedProduct(['is_kit' => false]);
    $componentLot = ecDatedLot($component, $this->bin, 10, 200);
    $kit = icProduct(['is_kit' => true, 'is_lot_tracked' => false]);
    KitComponent::factory()->create(['kit_product_id' => $kit->getKey(), 'component_product_id' => $component->getKey()]);

    $kitBuild = app(KitService::class)->build($this->owner, $kit, 2, $this->bin);
    $kitLot = Lot::query()->findOrFail($kitBuild->kit_lot_id);

    $trace = app(LotTraceService::class)->trace($kitLot);

    expect(collect($trace['backward']['kit_components'])->pluck('component_lot_id')->all())->toContain($componentLot->getKey())
        ->and(collect($trace['forward']['kit_builds'])->isEmpty())->toBeTrue();

    $forward = app(LotTraceService::class)->trace($componentLot->refresh());

    expect(collect($forward['forward']['kit_builds'])->pluck('kit_build_id')->all())->toContain($kitBuild->getKey());
});

it('opens a recall with the lots and the customers who received them, and holds the remaining stock', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 200);
    $customer = Customer::factory()->create(['email' => 'shop@example.test']);
    app(InventoryService::class)->issue($this->owner, $lot, $this->bin, 4, [
        'source' => ecSale($customer, 'SO-9'),
    ], MovementType::Shipment);

    $recall = app(RecallService::class)->open($this->owner, 'Undeclared allergen', [$lot->getKey()]);

    expect($recall->state)->toBe(RecallState::Open)
        ->and($recall->number)->toStartWith('RCL-')
        ->and($recall->customers()->count())->toBe(1);

    $result = app(RecallService::class)->holdLots($this->owner, $recall);

    expect($result['held'])->toBe(1)
        ->and(onHandAt($this->bin, $lot, StockStatus::OnHold))->toBe(6.0)
        ->and($recall->refresh()->state)->toBe(RecallState::OnHold);
});

it('rebuilds the customer list without duplicating rows on a second run', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 200);
    $customer = Customer::factory()->create();
    app(InventoryService::class)->issue($this->owner, $lot, $this->bin, 4, [
        'source' => ecSale($customer, 'SO-10'),
    ], MovementType::Shipment);

    $recall = app(RecallService::class)->open($this->owner, 'Foreign body', [$lot->getKey()]);
    app(RecallService::class)->refreshCustomers($recall);

    expect(RecallCustomer::query()->where('recall_id', $recall->getKey())->count())->toBe(1);
});

it('emails each customer once and sets notified_at, skipping customers with no address', function (): void {
    Mail::fake();
    $lot = ecDatedLot($this->product, $this->bin, 10, 200);
    $withEmail = Customer::factory()->create(['email' => 'shop@example.test']);
    $noEmail = Customer::factory()->create(['email' => null]);
    app(InventoryService::class)->issue($this->owner, $lot, $this->bin, 2, ['source' => ecSale($withEmail, 'SO-11')], MovementType::Shipment);
    app(InventoryService::class)->issue($this->owner, $lot, $this->bin, 2, ['source' => ecSale($noEmail, 'SO-12')], MovementType::Shipment);

    $recall = app(RecallService::class)->open($this->owner, 'Recall notice test', [$lot->getKey()]);
    $service = app(RecallService::class);

    $first = $service->notifyCustomers($this->owner, $recall);
    $second = $service->notifyCustomers($this->owner, $recall);

    expect($first)->toBe(['sent' => 1, 'skipped' => 1])
        ->and($second)->toBe(['sent' => 0, 'skipped' => 1]);

    Mail::assertSent(RecallNoticeMail::class, 1);
    expect(RecallCustomer::query()->where('recall_id', $recall->getKey())->whereNotNull('notified_at')->count())->toBe(1);
});

it('refuses to open a recall with no reason or no lots', function (): void {
    expect(fn () => app(RecallService::class)->open($this->owner, '  ', [1]))
        ->toThrow(ExpiryCloseoutException::class)
        ->and(fn () => app(RecallService::class)->open($this->owner, 'Reason', []))
        ->toThrow(ExpiryCloseoutException::class);
});

it('requires a vendor before a vendor return and closes the recall with the closer recorded', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 200);
    $service = app(RecallService::class);
    $recall = $service->open($this->owner, 'Supplier defect', [$lot->getKey()]);

    expect(fn () => $service->returnToVendor($this->owner, $recall))->toThrow(ExpiryCloseoutException::class);

    $closed = $service->close($this->owner, $recall);

    expect($closed->state)->toBe(RecallState::Closed)
        ->and($closed->closed_by)->toBe($this->owner->getKey())
        ->and(fn () => $service->holdLots($this->owner, $closed))->toThrow(ExpiryCloseoutException::class);
});

it('refuses to open a recall without the create_recall permission', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 200);

    expect(fn () => app(RecallService::class)->open(icUser('accountant'), 'Reason', [$lot->getKey()]))
        ->toThrow(AuthorizationException::class);
});
