<?php

use App\Filament\Pages\ExpiryDashboard;
use App\Filament\Pages\LotTrace;
use App\Filament\Resources\CloseoutReviews\Pages\ListCloseoutReviews;
use App\Filament\Resources\CloseoutReviews\Pages\ViewCloseoutReview;
use App\Filament\Resources\Lots\Pages\ListLots;
use App\Filament\Resources\NrvWritedowns\Pages\ListNrvWritedowns;
use App\Filament\Resources\Recalls\Pages\CreateRecall;
use App\Filament\Resources\Recalls\Pages\ListRecalls;
use App\Filament\Resources\Recalls\Pages\ViewRecall;
use App\Models\CloseoutReview;
use App\Models\MarkdownRule;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\ProductUnit;
use App\Models\Recall;
use App\Models\User;
use App\Services\Closeout\CloseoutReviewService;
use App\Services\Closeout\NrvWritedownService;
use App\Services\Expiry\LotStagingService;
use App\Services\Pricing\MarkdownService;
use App\Services\Recall\RecallService;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;

require_once __DIR__.'/../ExpiryCloseout/ExpiryCloseoutFixtures.php';

/*
| The Phase 08 screens: each page renders for the role that holds it, create goes through the service, and the cost
| columns and figures are hidden from roles without view_cost.
*/

/**
 * A user who may view NRV write-downs but holds no cost permission. The cost columns must stay hidden.
 */
function nrvViewer(): User
{
    $role = Role::query()->firstOrCreate(['name' => 'nrv-viewer', 'guard_name' => 'web']);
    $role->givePermissionTo('view_any_nrv_writedown');

    $user = User::factory()->create();
    $user->assignRole($role);
    $user->refresh();

    return $user;
}

beforeEach(function (): void {
    ecReferenceData();

    $this->owner = ownerUser();
    $this->actingAs($this->owner);

    $this->warehouse = ecWarehouse();
    $this->bin = icBin($this->warehouse);
    $this->product = ecDatedProduct(['is_web_enabled' => true]);
    $unit = ProductUnit::factory()->piece()->create(['product_id' => $this->product->getKey()]);
    $retail = PriceList::factory()->retail()->create();
    PriceListItem::factory()->forList($retail)->forUnit($unit)->priced(1000)->create();
});

it('renders the expiry dashboard with stock by stage and aging', function (): void {
    ecDatedLot($this->product, $this->bin, 10, 20);
    app(LotStagingService::class)->stageNightly($this->owner);

    Livewire::test(ExpiryDashboard::class)
        ->assertSuccessful()
        ->assertSee('Closeout')
        ->assertSee('Expiring in the next 30 days');
});

it('hides the stock value on the expiry dashboard from a role without view_cost', function (): void {
    ecDatedLot($this->product, $this->bin, 10, 20);
    app(LotStagingService::class)->stageNightly($this->owner);

    $inventory = icUser('inventory');
    $this->actingAs($inventory);

    expect($inventory->can('view_cost'))->toBeFalse();

    Livewire::test(ExpiryDashboard::class)
        ->assertSuccessful()
        ->assertDontSee('Value');
});

it('shows the expiry dashboard only to a role that holds view_expiry_dashboard', function (): void {
    $this->actingAs(icUser('seller'));

    expect(ExpiryDashboard::canAccess())->toBeFalse();
});

it('traces a chosen lot on the lot trace page', function (): void {
    $lot = ecDatedLot($this->product, $this->bin, 10, 200);

    Livewire::test(LotTrace::class, ['lotId' => $lot->getKey()])
        ->assertSuccessful()
        ->assertSee('Backward: where it came from')
        ->assertSee('Forward: where it went');
});

it('lists closeout reviews and opens one with its lines', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($dated, 20);
    app(LotStagingService::class)->stageNightly($this->owner);
    $review = app(CloseoutReviewService::class)->generate(Carbon::now(), $this->warehouse);

    Livewire::test(ListCloseoutReviews::class)->assertSuccessful()->assertCanSeeTableRecords([$review]);
    Livewire::test(ViewCloseoutReview::class, ['record' => $review->getRouteKey()])->assertSuccessful();
});

it('generates this week closeout review from the list page and refuses a second one', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);
    ecSetDaysLeft($dated, 20);
    app(LotStagingService::class)->stageNightly($this->owner);

    Livewire::test(ListCloseoutReviews::class)
        ->callAction('generateCloseoutReview');

    expect(CloseoutReview::query()->count())->toBe(1);

    Livewire::test(ListCloseoutReviews::class)
        ->callAction('generateCloseoutReview');

    expect(CloseoutReview::query()->count())->toBe(1);
});

it('lists NRV write-downs with their cost columns for an accountant', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20, 900);
    app(MarkdownService::class)->applyRule($dated, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
    $writedown = app(NrvWritedownService::class)->propose($dated->refresh());

    $accountant = userWithRole('accountant');
    $this->actingAs($accountant);

    Livewire::test(ListNrvWritedowns::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$writedown])
        ->assertTableColumnVisible('writedown_cents');
});

it('hides NRV cost columns from a role without view_cost', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20, 900);
    app(MarkdownService::class)->applyRule($dated, MarkdownRule::query()->where('name', 'Expiry 30 days: 40% off, closeout')->firstOrFail(), $this->owner);
    app(NrvWritedownService::class)->propose($dated->refresh());

    $viewer = nrvViewer();
    $this->actingAs($viewer);

    expect($viewer->can('view_any_nrv_writedown'))->toBeTrue()
        ->and($viewer->can('view_cost'))->toBeFalse();

    Livewire::test(ListNrvWritedowns::class)
        ->assertSuccessful()
        ->assertTableColumnHidden('writedown_cents')
        ->assertTableColumnHidden('unit_cost_cents');
});

it('creates a recall through the service from the create page, with its customer list', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 200);

    Livewire::test(CreateRecall::class)
        ->fillForm([
            'reason' => 'Foreign body reported',
            'lot_ids' => [$dated->getKey()],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $recall = Recall::query()->latest('id')->firstOrFail();

    expect($recall->reason)->toBe('Foreign body reported')
        ->and($recall->lots()->pluck('lots.id')->all())->toBe([$dated->getKey()]);
});

it('lists and views recalls', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 200);
    $recall = app(RecallService::class)->open($this->owner, 'Label error', [$dated->getKey()]);

    Livewire::test(ListRecalls::class)->assertSuccessful()->assertCanSeeTableRecords([$recall]);
    Livewire::test(ViewRecall::class, ['record' => $recall->getRouteKey()])->assertSuccessful();
});

it('lists lots with the expiry columns and the expiry actions', function (): void {
    $dated = ecDatedLot($this->product, $this->bin, 10, 20);

    Livewire::test(ListLots::class)
        ->assertSuccessful()
        ->assertCanSeeTableRecords([$dated])
        ->assertTableActionVisible('applyLotMarkdown', $dated)
        ->assertTableActionVisible('traceLot', $dated);
});
