<?php

use Illuminate\Support\Facades\Schema;

/*
| Phase 04 tables follow the house schema rules: soft deletes and nullable business columns.
*/

it('gives every inventory table a deleted_at column', function (string $table) {
    expect(Schema::hasColumn($table, 'deleted_at'))->toBeTrue();
})->with([
    'warehouses',
    'zones',
    'locations',
    'lots',
    'pallets',
    'stock_balances',
    'stock_reservations',
    'product_stock_summaries',
]);

it('makes every inventory business column nullable', function (string $table) {
    $protected = ['id', 'created_at', 'updated_at', 'deleted_at'];

    $required = collect(Schema::getColumns($table))
        ->reject(fn (array $column): bool => in_array($column['name'], $protected, true))
        ->reject(fn (array $column): bool => $column['nullable'])
        ->pluck('name')
        ->all();

    expect($required)->toBe([]);
})->with([
    'warehouses',
    'zones',
    'locations',
    'lots',
    'pallets',
    'stock_balances',
    'stock_movements',
    'stock_reservations',
    'product_stock_summaries',
]);
