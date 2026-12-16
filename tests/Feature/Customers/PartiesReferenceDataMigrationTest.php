<?php

use App\Enums\CustomerType;
use App\Models\DocumentSequence;
use App\Models\PaymentTerm;
use App\Services\Customers\CustomerService;

/**
 * Databases created before Phase 03 never ran the new seeders, so the migration must add the reference data
 * customers, vendors and agreements depend on.
 */
function runPartiesReferenceDataMigration(): void
{
    $migration = require database_path('migrations/2026_12_16_100330_seed_parties_reference_data.php');
    $migration->up();
}

it('adds the payment terms and document sequences an older database is missing', function (): void {
    PaymentTerm::query()->forceDelete();
    DocumentSequence::query()->whereIn('document_type', ['customer', 'vendor', 'distribution_agreement'])->forceDelete();

    runPartiesReferenceDataMigration();

    expect(PaymentTerm::query()->pluck('code')->all())->toContain('COD', 'PREPAID', 'NET15', 'NET30')
        ->and(DocumentSequence::query()->whereIn('document_type', ['customer', 'vendor', 'distribution_agreement'])->count())->toBe(3);

    $customer = app(CustomerService::class)->create(ownerUser(), [
        'type' => CustomerType::Retail,
        'first_name' => 'Ana',
        'last_name' => 'Lopez',
    ]);

    expect($customer->account_number)->toBe('CUS-000001')
        ->and($customer->paymentTerm->code)->toBe('COD');
});

it('keeps existing terms and sequence counters untouched', function (): void {
    PaymentTerm::query()->where('code', 'NET30')->update(['name' => 'Net 30 (owner edit)']);
    DocumentSequence::query()->where('document_type', 'customer')->update(['next_number' => 42]);

    runPartiesReferenceDataMigration();

    expect(PaymentTerm::query()->where('code', 'NET30')->value('name'))->toBe('Net 30 (owner edit)')
        ->and(PaymentTerm::query()->where('code', 'NET30')->count())->toBe(1)
        ->and(DocumentSequence::query()->where('document_type', 'customer')->value('next_number'))->toBe(42);
});
