<?php

use App\Enums\ApprovalRuleKey;
use App\Models\ApprovalDelegation;
use App\Models\ApprovalRequest;
use App\Models\ApprovalRule;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DistributionAgreement;
use App\Models\DocumentSequence;
use App\Models\MarkdownRule;
use App\Models\PaymentTerm;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ReasonCode;
use App\Models\Role;
use App\Models\TaxCategory;
use App\Models\UnitOfMeasure;
use App\Models\Vendor;
use Database\Seeders\ApprovalRulesSeeder;
use Spatie\Activitylog\Models\Activity;

/*
| Every admin page renders for the owner. Catches broken schemas, columns and settings pages
| that have no dedicated test.
*/

beforeEach(function () {
    $this->seed(ApprovalRulesSeeder::class);
    $this->actingAs(ownerUser());
});

it('renders every admin index and form page', function (string $routeName) {
    $this->get(route($routeName))->assertOk();
})->with([
    'filament.admin.pages.dashboard',
    'filament.admin.pages.access-report',
    'filament.admin.pages.manage-approval-settings',
    'filament.admin.pages.manage-company-settings',
    'filament.admin.pages.manage-inventory-settings',
    'filament.admin.pages.manage-security-settings',
    'filament.admin.resources.activity-logs.index',
    'filament.admin.resources.warehouses.index',
    'filament.admin.resources.warehouses.create',
    'filament.admin.resources.locations.index',
    'filament.admin.resources.locations.create',
    'filament.admin.resources.lots.index',
    'filament.admin.resources.receipts.index',
    'filament.admin.resources.putaway-tasks.index',
    'filament.admin.resources.stock-counts.index',
    'filament.admin.resources.stock-counts.create',
    'filament.admin.resources.stock-adjustments.index',
    'filament.admin.resources.stock-adjustments.create',
    'filament.admin.resources.transfers.index',
    'filament.admin.resources.transfers.create',
    'filament.admin.resources.disposals.index',
    'filament.admin.resources.disposals.create',
    'filament.admin.resources.kit-builds.index',
    'filament.admin.resources.unit-conversions.index',
    'filament.admin.resources.replenishment-tasks.index',
    'filament.admin.resources.label-print-jobs.index',
    'filament.admin.pages.manage-receiving-settings',
    'filament.admin.resources.stock-balances.index',
    'filament.admin.resources.stock-movements.index',
    'filament.admin.resources.pallets.index',
    'filament.admin.resources.approval-delegations.index',
    'filament.admin.resources.approval-delegations.create',
    'filament.admin.resources.approval-requests.index',
    'filament.admin.resources.approval-rules.index',
    'filament.admin.resources.document-sequences.index',
    'filament.admin.resources.reason-codes.index',
    'filament.admin.resources.reason-codes.create',
    'filament.admin.resources.roles.index',
    'filament.admin.resources.roles.create',
    'filament.admin.resources.users.index',
    'filament.admin.resources.users.create',
    'filament.admin.resources.products.index',
    'filament.admin.resources.products.create',
    'filament.admin.resources.categories.index',
    'filament.admin.resources.categories.create',
    'filament.admin.resources.brands.index',
    'filament.admin.resources.brands.create',
    'filament.admin.resources.tax-categories.index',
    'filament.admin.resources.tax-categories.create',
    'filament.admin.resources.units-of-measure.index',
    'filament.admin.resources.units-of-measure.create',
    'filament.admin.resources.price-lists.index',
    'filament.admin.resources.price-lists.create',
    'filament.admin.resources.markdown-rules.index',
    'filament.admin.resources.markdown-rules.create',
    'filament.admin.resources.vendors.index',
    'filament.admin.resources.vendors.create',
    'filament.admin.resources.distribution-agreements.index',
    'filament.admin.resources.distribution-agreements.create',
    'filament.admin.pages.manage-purchasing-settings',
    'filament.admin.resources.purchase-orders.index',
    'filament.admin.resources.purchase-orders.create',
    'filament.admin.resources.reorder-suggestions.index',
    'filament.admin.resources.vendor-deposits.index',
    'filament.admin.resources.vendor-deposits.create',
    'filament.admin.resources.customers.index',
    'filament.admin.resources.customers.create',
    'filament.admin.resources.credit-requests.index',
    'filament.admin.resources.payment-terms.index',
    'filament.admin.resources.payment-terms.create',
]);

it('lets an owner in without any second sign-in step', function () {
    $this->get(route('filament.admin.resources.users.index'))->assertOk();
});

it('renders every admin record page', function (string $routeName, Closure $record) {
    $this->get(route($routeName, ['record' => $record()]))->assertOk();
})->with([
    'activity log view' => ['filament.admin.resources.activity-logs.view', fn () => Activity::query()->firstOrFail()],
    'delegation edit' => ['filament.admin.resources.approval-delegations.edit', fn () => ApprovalDelegation::factory()->create()],
    'approval request view' => ['filament.admin.resources.approval-requests.view', fn () => ApprovalRequest::factory()->forRule(ApprovalRuleKey::WriteOff)->requestedBy(userWithRole('seller'))->create()],
    'approval rule edit' => ['filament.admin.resources.approval-rules.edit', fn () => ApprovalRule::query()->firstOrFail()],
    'document sequence edit' => ['filament.admin.resources.document-sequences.edit', fn () => DocumentSequence::factory()->create()],
    'reason code edit' => ['filament.admin.resources.reason-codes.edit', fn () => ReasonCode::factory()->create()],
    'role view' => ['filament.admin.resources.roles.view', fn () => Role::findByName('manager')],
    'role edit' => ['filament.admin.resources.roles.edit', fn () => Role::findByName('manager')],
    'user view' => ['filament.admin.resources.users.view', fn () => userWithRole('cashier')],
    'user edit' => ['filament.admin.resources.users.edit', fn () => userWithRole('cashier')],
    'product view' => ['filament.admin.resources.products.view', fn () => Product::factory()->withUnits()->create()],
    'product edit' => ['filament.admin.resources.products.edit', fn () => Product::factory()->withUnits()->create()],
    'category edit' => ['filament.admin.resources.categories.edit', fn () => Category::factory()->create()],
    'brand edit' => ['filament.admin.resources.brands.edit', fn () => Brand::factory()->create()],
    'tax category edit' => ['filament.admin.resources.tax-categories.edit', fn () => TaxCategory::query()->firstOrFail()],
    'unit of measure edit' => ['filament.admin.resources.units-of-measure.edit', fn () => UnitOfMeasure::query()->firstOrFail()],
    'price list edit' => ['filament.admin.resources.price-lists.edit', fn () => PriceList::factory()->retail()->create()],
    'markdown rule edit' => ['filament.admin.resources.markdown-rules.edit', fn () => MarkdownRule::factory()->forCategory(Category::factory()->create())->create()],
    'vendor edit' => ['filament.admin.resources.vendors.edit', fn () => Vendor::factory()->create()],
    'distribution agreement edit' => ['filament.admin.resources.distribution-agreements.edit', fn () => DistributionAgreement::factory()->create()],
    'customer edit' => ['filament.admin.resources.customers.edit', fn () => Customer::factory()->create()],
    'payment term edit' => ['filament.admin.resources.payment-terms.edit', fn () => PaymentTerm::factory()->create()],
]);
