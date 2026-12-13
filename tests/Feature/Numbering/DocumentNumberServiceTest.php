<?php

use App\Models\DocumentSequence;
use App\Services\Numbering\DocumentNumberService;
use Carbon\Carbon;

it('issues sequential numbers', function () {
    DocumentSequence::factory()->nonResetting()->create(['document_type' => 'test_doc', 'prefix' => 'TD', 'padding' => 4]);

    $service = app(DocumentNumberService::class);

    expect($service->next('test_doc'))->toBe('TD-'.now()->year.'-0001')
        ->and($service->next('test_doc'))->toBe('TD-'.now()->year.'-0002');
});

it('restarts yearly sequences in a new year', function () {
    Carbon::setTestNow(Carbon::parse('2026-06-01'));
    DocumentSequence::factory()->create(['document_type' => 'yearly_doc', 'prefix' => 'YD', 'padding' => 3, 'reset_yearly' => true]);

    $service = app(DocumentNumberService::class);
    $service->next('yearly_doc');
    $service->next('yearly_doc');

    Carbon::setTestNow(Carbon::parse('2027-01-02'));

    expect($service->next('yearly_doc'))->toBe('YD-2027-001');

    Carbon::setTestNow();
});
