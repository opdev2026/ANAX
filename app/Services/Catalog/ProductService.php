<?php

namespace App\Services\Catalog;

use App\Enums\ProductStatus;
use App\Enums\UnitCode;
use App\Models\Product;
use App\Models\ProductBarcode;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Models\UnitOfMeasure;
use App\Models\VariantAttribute;
use App\Rules\UniqueBarcode;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Product lifecycle: creation with the piece unit, activation checks, status changes and variant generation.
 */
class ProductService
{
    /**
     * Creates the product, its piece (base) unit and the other units with their barcodes, in one transaction.
     * Nothing is activated: a new product stays in Draft until activate() passes its checks.
     *
     * @param  array<string, mixed>  $data  Product attributes.
     * @param  list<array<string, mixed>>  $units  Unit rows; each may hold a `barcodes` list.
     */
    public function create(array $data, array $units = []): Product
    {
        return DB::transaction(function () use ($data, $units): Product {
            $product = Product::query()->create([
                ...$data,
                'slug' => $this->uniqueSlug((string) ($data['slug'] ?? $data['name'] ?? ''), (string) ($data['sku'] ?? '')),
                'status' => ProductStatus::Draft,
            ]);

            $this->syncUnits($product, $units);

            return $product;
        });
    }

    /**
     * Saves unit rows (and their barcodes) for a product. The piece row is always created or updated with factor 1.
     *
     * @param  list<array<string, mixed>>  $units
     */
    public function syncUnits(Product $product, array $units): void
    {
        $baseUnit = UnitOfMeasure::query()->firstOrCreate(
            ['code' => UnitCode::Piece->value],
            ['name' => 'Piece', 'abbreviation' => 'pc', 'is_base' => true],
        );

        $hasDefaultSale = collect($units)->contains(fn (array $unit): bool => (bool) ($unit['is_default_sale'] ?? false));

        $pieceRow = collect($units)->first(fn (array $unit): bool => (int) ($unit['unit_of_measure_id'] ?? 0) === $baseUnit->getKey());

        $piece = ProductUnit::query()->firstOrNew([
            'product_id' => $product->getKey(),
            'unit_of_measure_id' => $baseUnit->getKey(),
        ]);

        $piece->fill([
            ...Arr::only($pieceRow ?? [], ['can_buy', 'can_sell', 'can_sell_retail', 'is_default_purchase', 'is_default_sale', 'weight_lb', 'length_in', 'width_in', 'height_in']),
            'factor' => 1,
            'can_sell' => $pieceRow['can_sell'] ?? true,
            'is_default_sale' => $pieceRow['is_default_sale'] ?? ! $hasDefaultSale,
        ])->save();

        $this->syncBarcodes($piece, $pieceRow['barcodes'] ?? []);

        foreach ($units as $unit) {
            if ((int) ($unit['unit_of_measure_id'] ?? 0) === $baseUnit->getKey()) {
                continue;
            }

            $saved = ProductUnit::query()->firstOrNew([
                'product_id' => $product->getKey(),
                'unit_of_measure_id' => $unit['unit_of_measure_id'],
            ]);

            $saved->fill([
                ...Arr::only($unit, ['factor', 'can_buy', 'can_sell', 'can_sell_retail', 'is_default_purchase', 'is_default_sale', 'weight_lb', 'length_in', 'width_in', 'height_in']),
            ])->save();

            $this->syncBarcodes($saved, $unit['barcodes'] ?? []);
        }
    }

    /**
     * @throws ProductActivationException listing what is still missing
     */
    public function activate(Product $product): Product
    {
        $missing = $product->missingActivationRequirements();

        if ($missing !== []) {
            throw new ProductActivationException($missing);
        }

        $product->forceFill([
            'status' => ProductStatus::Active,
            'activated_at' => now(),
        ])->save();

        return $product;
    }

    public function deactivate(Product $product): Product
    {
        return $this->changeStatus($product, ProductStatus::Inactive);
    }

    public function discontinue(Product $product): Product
    {
        return $this->changeStatus($product, ProductStatus::Discontinued);
    }

    /**
     * Creates one variant per combination of the attribute values that does not exist yet.
     *
     * @param  list<array{name: string, values: list<string>}>  $attributes
     * @return int Number of variants created.
     */
    public function generateVariants(Product $product, array $attributes): int
    {
        $attributes = array_values(array_filter(
            $attributes,
            fn (array $attribute): bool => trim((string) $attribute['name']) !== '' && $attribute['values'] !== [],
        ));

        if ($attributes === []) {
            throw ValidationException::withMessages(['attributes' => 'Add at least one attribute with values.']);
        }

        return DB::transaction(function () use ($product, $attributes): int {
            foreach ($attributes as $position => $attribute) {
                VariantAttribute::query()->updateOrCreate(
                    ['product_id' => $product->getKey(), 'name' => trim($attribute['name'])],
                    ['values' => array_values($attribute['values']), 'sort_order' => $position],
                );
            }

            $existing = $product->variants()->get(['id', 'attribute_values'])
                ->map(fn (ProductVariant $variant): string => $this->variantKey($variant->attribute_values ?? []))
                ->all();

            $combinations = $this->cartesian($attributes);
            $newCombinations = array_values(array_filter(
                $combinations,
                fn (array $combination): bool => ! in_array($this->variantKey($combination), $existing, true),
            ));

            $candidateSkus = array_map(
                fn (array $combination): string => $product->sku.'-'.Str::upper(Str::slug(implode('-', array_values($combination)))),
                $newCombinations,
            );

            $takenSkus = ProductVariant::query()->withTrashed()->whereIn('sku', $candidateSkus)->pluck('sku')->all();

            foreach ($newCombinations as $index => $combination) {
                $sku = $candidateSkus[$index];

                if (in_array($sku, $takenSkus, true)) {
                    $sku .= '-'.($index + 1);
                }

                ProductVariant::query()->create([
                    'product_id' => $product->getKey(),
                    'sku' => $sku,
                    'attribute_values' => $combination,
                    'is_active' => true,
                ]);
            }

            if (! $product->has_variants) {
                $product->forceFill(['has_variants' => true])->save();
            }

            return count($newCombinations);
        });
    }

    /**
     * Sets, changes or removes (null) the barcode of a variant on the base unit.
     *
     * @throws ValidationException when the barcode belongs to another row
     */
    public function assignVariantBarcode(ProductVariant $variant, ?string $barcode): void
    {
        DB::transaction(function () use ($variant, $barcode): void {
            $current = ProductBarcode::query()->where('product_variant_id', $variant->getKey())->first();

            if ($barcode === null || trim($barcode) === '') {
                $current?->delete();

                return;
            }

            $this->assertBarcodeAvailable($barcode, $current?->getKey());

            $baseUnit = ProductUnit::query()
                ->where('product_id', $variant->product_id)
                ->whereRelation('unitOfMeasure', 'is_base', true)
                ->firstOrFail();

            if ($current === null) {
                ProductBarcode::query()->create([
                    'product_id' => $variant->product_id,
                    'product_variant_id' => $variant->getKey(),
                    'product_unit_id' => $baseUnit->getKey(),
                    'barcode' => $barcode,
                    'type' => 'upc',
                    'is_primary' => true,
                ]);

                return;
            }

            $current->update(['barcode' => $barcode]);
        });
    }

    private function changeStatus(Product $product, ProductStatus $status): Product
    {
        if ($product->status === ProductStatus::Discontinued) {
            throw ValidationException::withMessages(['status' => 'A discontinued product cannot change status.']);
        }

        $product->forceFill(['status' => $status])->save();

        return $product;
    }

    /**
     * @param  list<array<string, mixed>>  $barcodes
     */
    private function syncBarcodes(ProductUnit $unit, array $barcodes): void
    {
        foreach ($barcodes as $row) {
            $code = trim((string) ($row['barcode'] ?? ''));

            if ($code === '') {
                continue;
            }

            $this->assertBarcodeAvailable($code);

            ProductBarcode::query()->create([
                'product_id' => $unit->product_id,
                'product_unit_id' => $unit->getKey(),
                'barcode' => $code,
                'type' => $row['type'] ?? 'upc',
                'is_primary' => (bool) ($row['is_primary'] ?? false),
            ]);
        }
    }

    /**
     * @throws ValidationException
     */
    private function assertBarcodeAvailable(string $barcode, ?int $ignoreBarcodeId = null): void
    {
        $message = UniqueBarcode::conflictMessage($barcode, $ignoreBarcodeId);

        if ($message !== null) {
            throw ValidationException::withMessages(['barcode' => $message]);
        }
    }

    private function uniqueSlug(string $name, string $sku): string
    {
        $slug = Str::slug($name);

        if (! Product::query()->withTrashed()->where('slug', $slug)->exists()) {
            return $slug;
        }

        return Str::slug($name.'-'.$sku);
    }

    /**
     * @param  array<string, mixed>  $attributeValues
     */
    private function variantKey(array $attributeValues): string
    {
        ksort($attributeValues);

        return json_encode($attributeValues, JSON_THROW_ON_ERROR);
    }

    /**
     * @param  list<array{name: string, values: list<string>}>  $attributes
     * @return list<array<string, string>>
     */
    private function cartesian(array $attributes): array
    {
        /** @var Collection<int, array<string, string>> $combinations */
        $combinations = collect([[]]);

        foreach ($attributes as $attribute) {
            $combinations = $combinations->flatMap(
                fn (array $combination): array => array_map(
                    fn (string $value): array => [...$combination, trim($attribute['name']) => (string) $value],
                    array_values($attribute['values']),
                ),
            );
        }

        return $combinations->values()->all();
    }
}
