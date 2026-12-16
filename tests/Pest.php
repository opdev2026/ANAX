<?php

use App\Models\Role;
use App\Models\User;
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
