<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

it('allows nullable columns on the users table', function () {
    DB::table('users')->insert([
        'email' => 'nullable@example.test',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    expect(User::query()->where('email', 'nullable@example.test')->exists())->toBeTrue();
});

it('marks app-owned columns as nullable', function () {
    $columns = collect(Schema::getColumns('roles'))->keyBy('name');

    expect($columns['name']['nullable'])->toBeTrue()
        ->and($columns['alert_on_new_device']['nullable'])->toBeTrue()
        ->and($columns['is_system']['nullable'])->toBeTrue()
        ->and($columns['description']['nullable'])->toBeTrue();
});

it('soft deletes users instead of removing the row', function () {
    $user = User::factory()->create();

    $user->delete();

    expect(User::query()->find($user->id))->toBeNull()
        ->and(User::withTrashed()->find($user->id)?->deleted_at)->not->toBeNull();
});

it('gives every soft-deleting table a deleted_at column', function (string $table) {
    expect(Schema::hasColumn($table, 'deleted_at'))->toBeTrue();
})->with([
    'users',
    'roles',
    'permissions',
    'user_approval_limits',
    'role_approval_limits',
    'approval_rules',
    'approval_delegations',
    'approval_requests',
    'reason_codes',
    'document_sequences',
    'login_attempts',
    'user_devices',
]);

it('gives every pivot table an id column', function (string $table) {
    expect(Schema::hasColumn($table, 'id'))->toBeTrue();
})->with([
    'model_has_roles',
    'model_has_permissions',
    'role_has_permissions',
]);
