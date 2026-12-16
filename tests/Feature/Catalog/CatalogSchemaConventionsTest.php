<?php

use Illuminate\Support\Facades\Schema;

/*
| Phase 02 tables follow the schema conventions: every column nullable except id and timestamps,
| soft deletes on every non-pivot table.
*/

it('makes every catalog column nullable except id and timestamps', function (string $table) {
    $columns = collect(Schema::getColumns($table));

    $required = $columns
        ->reject(fn (array $column): bool => in_array($column['name'], ['id', 'created_at', 'updated_at', 'deleted_at'], true))
        ->reject(fn (array $column): bool => (bool) $column['nullable'])
        ->pluck('name')
        ->all();

    $hasSoftDeletes = $columns->contains(fn (array $column): bool => $column['name'] === 'deleted_at');

    expect($required)->toBe([])
        ->and($hasSoftDeletes)->toBeTrue();
})->with([
    'units_of_measure' => 'unit_of_measures',
    'categories' => 'categories',
    'brands' => 'brands',
    'tax_categories' => 'tax_categories',
    'products' => 'products',
    'variant_attributes' => 'variant_attributes',
    'product_variants' => 'product_variants',
    'product_units' => 'product_units',
    'product_barcodes' => 'product_barcodes',
    'price_lists' => 'price_lists',
    'price_list_items' => 'price_list_items',
    'price_breaks' => 'price_breaks',
    'markdown_rules' => 'markdown_rules',
]);
