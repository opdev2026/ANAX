<?php

use App\Enums\ApprovalRuleKey;
use App\Enums\PutawayTaskStatus;
use App\Models\ApprovalRule;
use App\Models\PutawayTask;
use App\Models\Receipt;
use Database\Seeders\ReceivingDemoSeeder;

require_once __DIR__.'/ReceivingFixtures.php';

it('adds the receiving reference data once, and running the migration again changes nothing', function (): void {
    $migration = require database_path('migrations/2026_12_19_170008_seed_receiving_reference_data.php');

    $migration->up();
    $rules = ApprovalRule::query()->where('key', ApprovalRuleKey::ShortShelfLifeAcceptance->value)->count();
    $migration->up();

    expect($rules)->toBeGreaterThanOrEqual(1)
        ->and(ApprovalRule::query()->where('key', ApprovalRuleKey::ShortShelfLifeAcceptance->value)->count())->toBe($rules);
});

it('seeds a confirmed demo receipt with its put-away pending against a sent order', function (): void {
    receivingSetup();
    ownerUser();

    (new ReceivingDemoSeeder)->run();

    expect(Receipt::query()->count())->toBe(1)
        ->and(Receipt::query()->sole()->state->value)->toBe('confirmed')
        ->and(PutawayTask::query()->sole()->status)->toBe(PutawayTaskStatus::Pending);
});

it('skips the demo receipt quietly when there is no sent order', function (): void {
    ownerUser();

    (new ReceivingDemoSeeder)->run();

    expect(Receipt::query()->count())->toBe(0);
});
