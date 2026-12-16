<?php

use App\Enums\UnitCode;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\UnitOfMeasure;
use Livewire\Livewire;

it('saves a new unit with its barcodes from the product edit form', function () {
    $this->actingAs(ownerUser());
    $product = Product::factory()->withUnits()->create();
    $piece = ProductUnit::query()->where('product_id', $product->getKey())->whereRelation('unitOfMeasure', 'is_base', true)->sole();
    $pallet = UnitOfMeasure::query()->where('code', UnitCode::Pallet->value)->firstOrFail();

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm([
            'units' => [
                'record-'.$piece->getKey() => [
                    'unit_of_measure_id' => $piece->unit_of_measure_id,
                    'factor' => 1,
                    'can_sell' => true,
                    'is_default_sale' => true,
                    'barcodes' => [],
                ],
                'new-pallet' => [
                    'unit_of_measure_id' => $pallet->getKey(),
                    'factor' => 960,
                    'can_buy' => true,
                    'can_sell' => true,
                    'barcodes' => [
                        'new-barcode' => ['barcode' => '7777000011112', 'type' => 'case_code', 'is_primary' => false],
                    ],
                ],
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $palletUnit = ProductUnit::query()->where('product_id', $product->getKey())->where('unit_of_measure_id', $pallet->getKey())->sole();

    expect((float) $palletUnit->factor)->toBe(960.0)
        ->and(ProductBarcode::query()->where('barcode', '7777000011112')->value('product_unit_id'))->toBe($palletUnit->getKey());
});

it('rejects a barcode that another product already uses from the edit form', function () {
    $this->actingAs(ownerUser());
    $other = Product::factory()->withUnits()->create();
    ProductBarcode::factory()->forUnit(ProductUnit::query()->where('product_id', $other->getKey())->firstOrFail())->create(['barcode' => '5550000000001']);

    $product = Product::factory()->withUnits()->create();
    $piece = ProductUnit::query()->where('product_id', $product->getKey())->firstOrFail();

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm([
            'units' => [
                'record-'.$piece->getKey() => [
                    'unit_of_measure_id' => $piece->unit_of_measure_id,
                    'factor' => 1,
                    'barcodes' => [
                        'new-barcode' => ['barcode' => '5550000000001', 'type' => 'upc', 'is_primary' => true],
                    ],
                ],
            ],
        ])
        ->call('save')
        ->assertHasFormErrors();

    expect(ProductBarcode::query()->where('barcode', '5550000000001')->count())->toBe(1);
});

it('refuses to remove the base piece unit from the edit form', function () {
    $this->actingAs(ownerUser());
    $product = Product::factory()->withUnits()->create();
    $piece = ProductUnit::query()->where('product_id', $product->getKey())->whereRelation('unitOfMeasure', 'is_base', true)->sole();

    $component = Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()]);
    $withoutPiece = collect($component->get('data.units'))->reject(fn (array $unit): bool => (int) $unit['unit_of_measure_id'] === (int) $piece->unit_of_measure_id)->all();

    $component->set('data.units', $withoutPiece)
        ->call('save')
        ->assertHasFormErrors(['units']);

    expect($piece->fresh()?->trashed())->toBeFalse();
});

it('hides the delete button on the piece unit only', function () {
    $this->actingAs(ownerUser());
    $product = Product::factory()->withUnits()->create();
    $piece = ProductUnit::query()->where('product_id', $product->getKey())->whereRelation('unitOfMeasure', 'is_base', true)->sole();
    $other = ProductUnit::query()->where('product_id', $product->getKey())->whereKeyNot($piece->getKey())->firstOrFail();

    Livewire::test(EditProduct::class, ['record' => $product->getRouteKey()])
        ->assertFormComponentActionHidden('units', 'delete', ['item' => 'record-'.$piece->getKey()])
        ->assertFormComponentActionVisible('units', 'delete', ['item' => 'record-'.$other->getKey()]);
});
