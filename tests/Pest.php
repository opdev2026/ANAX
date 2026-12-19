<?php

use App\Enums\StockStatus;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\Role;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use Database\Seeders\DocumentSequenceSeeder;
use Database\Seeders\PaymentTermSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Database\Seeders\TaxCategorySeeder;
use Database\Seeders\UnitOfMeasureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against a fresh in-memory database with the registry roles and permissions seeded.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->seed(UnitOfMeasureSeeder::class);
        $this->seed(TaxCategorySeeder::class);
        $this->seed(DocumentSequenceSeeder::class);
        $this->seed(PaymentTermSeeder::class);
    })
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
*/

// No custom expectations yet.

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * Number of database queries the callback issues.
 */
function countQueries(Closure $callback): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    try {
        $callback();

        return count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
    }
}

/**
 * Asserts the callback issues at most $max database queries (N+1 guard).
 */
function expectQueryCountAtMost(int $max, Closure $callback): void
{
    $count = countQueries($callback);

    expect($count <= $max)->toBeTrue("Ran {$count} queries, expected at most {$max}.");
}

/**
 * N+1 guard for pages and services: the query count must not grow with the number of rows.
 *
 * Runs $measure once to warm caches, measures it, calls $addRows, then measures again.
 * Seed at least one row before calling it: eager loads are skipped on empty results.
 */
function expectQueryCountToStayFlat(Closure $measure, Closure $addRows): void
{
    $measure();
    $before = countQueries($measure);

    $addRows();
    $measure(); // re-warm caches the new rows invalidated (e.g. the permission cache)
    $after = countQueries($measure);

    expect($after)->toBeLessThanOrEqual($before, "Query count grew from {$before} to {$after} after adding rows (N+1).");
}

/**
 * An active user holding the given seeded role.
 *
 * @param  array<string, mixed>  $attributes
 */
function userWithRole(string $role, array $attributes = []): User
{
    $user = User::factory()->create($attributes);

    $user->assignRole(Role::query()->where('name', $role)->firstOrFail());

    return $user->refresh();
}

/**
 * The seeded owner: passes every gate through Gate::before.
 */
function ownerUser(): User
{
    return userWithRole('owner');
}

/**
 * A storage location in the given warehouse (a new warehouse when none is given). Its zone is not set.
 *
 * @param  array<string, mixed>  $attributes
 */
function stockLocation(?Warehouse $warehouse = null, array $attributes = []): Location
{
    $warehouse ??= Warehouse::factory()->create();

    return Location::factory()->create(['warehouse_id' => $warehouse->getKey(), ...$attributes]);
}

/**
 * Receives stock through InventoryService as the seeded owner. Returns the Receipt movement; its lot is $movement->lot_id.
 *
 * @param  array<string, mixed>  $attributes
 */
function receiveStock(Product $product, Location $location, float $qty, int $unitCostCents = 500, array $attributes = []): StockMovement
{
    return app(InventoryService::class)->receive(ownerUser(), $product, $location, $qty, $unitCostCents, $attributes);
}

/**
 * The lot a receipt created.
 */
function lotOf(StockMovement $movement): Lot
{
    return Lot::query()->findOrFail($movement->lot_id);
}

/**
 * On-hand quantity of the balance at the location and status (all lots of the product when no lot is given).
 */
function onHandAt(Location $location, ?Lot $lot = null, StockStatus $status = StockStatus::Available): float
{
    return (float) StockBalance::query()
        ->where('location_id', $location->getKey())
        ->where('status', $status->value)
        ->when($lot !== null, fn ($query) => $query->where('lot_id', $lot?->getKey()))
        ->sum('qty_on_hand');
}
