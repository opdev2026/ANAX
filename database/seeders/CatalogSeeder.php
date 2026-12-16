<?php

namespace Database\Seeders;

use App\Enums\UnitCode;
use App\Models\Brand;
use App\Models\Category;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\TaxCategory;
use App\Models\UnitOfMeasure;
use App\Services\Catalog\ProductService;
use App\Services\Pricing\PriceService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;

/**
 * Local development catalog: a few categories, brands and products with units, barcodes and prices.
 * Runs the real services, so it also exercises the product and pricing code paths. Re-running skips existing SKUs.
 */
class CatalogSeeder extends Seeder
{
    public function run(ProductService $products, PriceService $prices): void
    {
        $this->call([
            UnitOfMeasureSeeder::class,
            TaxCategorySeeder::class,
            PriceListSeeder::class,
        ]);

        $produce = Category::query()->firstOrCreate(['slug' => 'produce'], ['name' => 'Produce', 'is_web_visible' => true]);
        $fruit = Category::query()->firstOrCreate(
            ['slug' => 'fruit'],
            ['name' => 'Fruit', 'parent_id' => $produce->getKey(), 'is_web_visible' => true, 'expiry_short_dated_days' => 7, 'expiry_alert_days' => [7, 3, 1]],
        );
        $dry = Category::query()->firstOrCreate(['slug' => 'dry-goods'], ['name' => 'Dry goods', 'is_web_visible' => true]);

        $brand = Brand::query()->firstOrCreate(['slug' => 'harbor-foods'], ['name' => 'Harbor Foods', 'is_web_visible' => true]);
        $taxable = TaxCategory::query()->where('code', 'TAXABLE')->firstOrFail();
        $nonTaxable = TaxCategory::query()->where('code', 'NON_TAXABLE')->firstOrFail();

        $retail = PriceList::query()->where('name', 'Retail')->firstOrFail();
        $wholesale = PriceList::query()->where('name', 'Wholesale')->firstOrFail();

        $definitions = [
            ['sku' => 'APL-GALA-3', 'name' => 'Gala Apples 3 lb bag', 'category' => $fruit, 'tax' => $nonTaxable, 'cost' => 240, 'retail' => 399, 'wholesale' => 289, 'carton' => 12],
            ['sku' => 'BNN-LOOSE', 'name' => 'Bananas loose', 'category' => $fruit, 'tax' => $nonTaxable, 'cost' => 35, 'retail' => 59, 'wholesale' => 42, 'carton' => 40],
            ['sku' => 'RICE-LNG-5', 'name' => 'Long grain rice 5 lb', 'category' => $dry, 'tax' => $taxable, 'cost' => 310, 'retail' => 549, 'wholesale' => 389, 'carton' => 6],
        ];

        $ean = 7_000_000_000_000;

        foreach ($definitions as $definition) {
            if (Product::query()->where('sku', $definition['sku'])->exists()) {
                continue;
            }

            $product = $products->create(
                [
                    'sku' => $definition['sku'],
                    'name' => $definition['name'],
                    'brand_id' => $brand->getKey(),
                    'category_id' => $definition['category']->getKey(),
                    'tax_category_id' => $definition['tax']->getKey(),
                    'standard_cost_cents' => $definition['cost'],
                    'is_web_enabled' => true,
                ],
                [
                    [
                        'unit_of_measure_id' => UnitOfMeasure::query()->where('code', UnitCode::Piece->value)->value('id'),
                        'can_sell' => true,
                        'is_default_sale' => true,
                        'barcodes' => [['barcode' => (string) ++$ean, 'type' => 'upc', 'is_primary' => true]],
                    ],
                    [
                        'unit_of_measure_id' => UnitOfMeasure::query()->where('code', UnitCode::Carton->value)->value('id'),
                        'factor' => $definition['carton'],
                        'can_buy' => true,
                        'is_default_purchase' => true,
                        'can_sell' => true,
                        'barcodes' => [['barcode' => (string) ++$ean, 'type' => 'case_code']],
                    ],
                ],
            );

            $piece = ProductUnit::query()->where('product_id', $product->getKey())->whereRelation('unitOfMeasure', 'is_base', true)->firstOrFail();

            $prices->setPrice($retail, $product, $piece, $definition['retail'], Carbon::now()->subDay());
            $prices->setPrice($wholesale, $product, $piece, $definition['wholesale'], Carbon::now()->subDay());

            $products->activate($product->refresh());
        }
    }
}
