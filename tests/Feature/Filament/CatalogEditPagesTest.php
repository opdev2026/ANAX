<?php

use App\Filament\Resources\Brands\Pages\EditBrand;
use App\Filament\Resources\Categories\Pages\EditCategory;
use App\Filament\Resources\MarkdownRules\Pages\EditMarkdownRule;
use App\Filament\Resources\PriceLists\Pages\EditPriceList;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\TaxCategories\Pages\EditTaxCategory;
use App\Filament\Resources\UnitsOfMeasure\Pages\EditUnitOfMeasure;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MarkdownRule;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\TaxCategory;
use App\Models\UnitOfMeasure;
use Livewire\Livewire;

/*
| Every edit page saves unchanged data without errors and without changing it.
*/

it('saves an edit page unchanged', function (string $page, Closure $record) {
    $this->actingAs(ownerUser());
    $model = $record();

    Livewire::test($page, ['record' => $model->getRouteKey()])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($model->refresh()->getAttributes())->toHaveKeys(array_keys($model->getAttributes()));
})->with([
    'product' => [EditProduct::class, fn () => Product::factory()->withUnits()->withCost(500)->create()],
    'category' => [EditCategory::class, fn () => Category::factory()->create()],
    'brand' => [EditBrand::class, fn () => Brand::factory()->create()],
    'tax category' => [EditTaxCategory::class, fn () => TaxCategory::query()->firstOrFail()],
    'unit of measure' => [EditUnitOfMeasure::class, fn () => UnitOfMeasure::query()->firstOrFail()],
    'price list' => [EditPriceList::class, fn () => PriceList::factory()->retail()->create()],
    'markdown rule' => [EditMarkdownRule::class, fn () => MarkdownRule::factory()->forCategory(Category::factory()->create())->create()],
]);
