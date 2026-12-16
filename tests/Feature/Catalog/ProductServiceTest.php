<?php

use App\Enums\ProductStatus;
use App\Enums\UnitCode;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\UnitOfMeasure;
use App\Rules\UniqueBarcode;
use App\Services\Catalog\ProductActivationException;
use App\Services\Catalog\ProductService;
use App\Services\Pricing\PriceService;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

it('creates a draft product with a piece unit as the base and default sale unit', function () {
    $product = app(ProductService::class)->create(['sku' => 'SKU-1', 'name' => 'Widget']);

    expect($product->status)->toBe(ProductStatus::Draft)
        ->and($product->slug)->toBe('widget');

    $piece = ProductUnit::query()->where('product_id', $product->getKey())->sole();

    expect((float) $piece->factor)->toBe(1.0)
        ->and($piece->is_default_sale)->toBeTrue()
        ->and($piece->unitOfMeasure->code)->toBe(UnitCode::Piece);
});

it('saves units and their nested barcodes on create', function () {
    $carton = UnitOfMeasure::query()->where('code', UnitCode::Carton->value)->firstOrFail();

    $product = app(ProductService::class)->create(
        ['sku' => 'SKU-2', 'name' => 'Case item'],
        [[
            'unit_of_measure_id' => $carton->getKey(),
            'factor' => 24,
            'can_buy' => true,
            'barcodes' => [['barcode' => '5000000000011', 'type' => 'case_code']],
        ]],
    );

    $cartonUnit = ProductUnit::query()->where('product_id', $product->getKey())->where('unit_of_measure_id', $carton->getKey())->sole();

    expect((float) $cartonUnit->factor)->toBe(24.0)
        ->and(ProductBarcode::query()->where('product_unit_id', $cartonUnit->getKey())->where('barcode', '5000000000011')->exists())->toBeTrue();
});

it('rejects a barcode already used by another product and links to it', function () {
    $service = app(ProductService::class);
    $owner = $service->create(['sku' => 'OWN-1', 'name' => 'Owner'], [[
        'unit_of_measure_id' => UnitOfMeasure::query()->where('code', UnitCode::Piece->value)->value('id'),
        'barcodes' => [['barcode' => '1234567890123', 'type' => 'upc']],
    ]]);

    $validator = Validator::make(
        ['barcode' => '1234567890123'],
        ['barcode' => [new UniqueBarcode(null)]],
    );

    expect($validator->fails())->toBeTrue()
        ->and($validator->errors()->first('barcode'))
        ->toContain('already used by OWN-1')
        ->toContain('/admin/products/'.$owner->getKey().'/edit');
});

it('lists every missing activation requirement and activates once complete', function () {
    $service = app(ProductService::class);
    $product = $service->create(['sku' => 'ACT-1', 'name' => 'To activate']);

    try {
        $service->activate($product);
        $this->fail('Activation should be blocked.');
    } catch (ProductActivationException $exception) {
        expect($exception->missing)->toContain('Cost')
            ->toContain('At least one active price')
            ->toContain('Barcode on the base unit');
    }

    $product->forceFill(['standard_cost_cents' => 100])->save();
    $piece = ProductUnit::query()->where('product_id', $product->getKey())->sole();
    ProductBarcode::factory()->forUnit($piece)->create();
    app(PriceService::class)->setPrice(
        PriceList::factory()->retail()->create(),
        $product,
        $piece,
        250,
        now()->subDay(),
    );

    $activated = $service->activate($product->refresh());

    expect($activated->status)->toBe(ProductStatus::Active)
        ->and($activated->activated_at)->not->toBeNull();
});

it('generates the cartesian product of variant attribute values without duplicates', function () {
    $service = app(ProductService::class);
    $product = Product::factory()->hasVariants()->create();

    $attributes = [
        ['name' => 'Size', 'values' => ['S', 'M']],
        ['name' => 'Color', 'values' => ['Red', 'Blue', 'Green']],
    ];

    expect($service->generateVariants($product, $attributes))->toBe(6)
        ->and($service->generateVariants($product, $attributes))->toBe(0)
        ->and($product->variants()->count())->toBe(6);
});

it('blocks a discontinued product from being discontinued again', function () {
    $service = app(ProductService::class);
    $product = Product::factory()->create(['status' => ProductStatus::Discontinued]);

    expect(fn () => $service->discontinue($product))->toThrow(ValidationException::class);
});
