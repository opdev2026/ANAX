<?php

use App\Filament\Resources\Brands\Pages\CreateBrand;
use App\Filament\Resources\Brands\Pages\ListBrands;
use App\Filament\Resources\Categories\Pages\CreateCategory;
use App\Filament\Resources\Categories\Pages\ListCategories;
use App\Filament\Resources\MarkdownRules\MarkdownRuleResource;
use App\Filament\Resources\MarkdownRules\Pages\EditMarkdownRule;
use App\Filament\Resources\PriceLists\Pages\ListPriceLists;
use App\Models\Brand;
use App\Models\Category;
use App\Models\MarkdownRule;
use App\Models\PriceList;
use Livewire\Livewire;

it('lists categories with the newest first', function () {
    $this->actingAs(ownerUser());
    $categories = Category::factory()->count(3)->create();

    Livewire::test(ListCategories::class)
        ->assertCanSeeTableRecords($categories->sortByDesc('id')->values(), inOrder: true);
});

it('lists brands with the newest first', function () {
    $this->actingAs(ownerUser());
    $brands = Brand::factory()->count(3)->create();

    Livewire::test(ListBrands::class)
        ->assertCanSeeTableRecords($brands->sortByDesc('id')->values(), inOrder: true);
});

it('lists price lists with the newest first', function () {
    $this->actingAs(ownerUser());
    $lists = PriceList::factory()->count(3)->create();

    Livewire::test(ListPriceLists::class)
        ->assertCanSeeTableRecords($lists->sortByDesc('id')->values(), inOrder: true);
});

it('creates a category from the form, with a slug and parent', function () {
    $this->actingAs(ownerUser());
    $parent = Category::factory()->create();

    Livewire::test(CreateCategory::class)
        ->fillForm([
            'parent_id' => $parent->getKey(),
            'name' => 'Frozen',
            'slug' => 'frozen',
            'is_web_visible' => true,
            'sort_order' => 0,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Category::query()->where('slug', 'frozen')->value('parent_id'))->toBe($parent->getKey());
});

it('creates a brand from the form', function () {
    $this->actingAs(ownerUser());

    Livewire::test(CreateBrand::class)
        ->fillForm(['name' => 'Acme', 'slug' => 'acme', 'is_web_visible' => true])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Brand::query()->where('slug', 'acme')->exists())->toBeTrue();
});

it('saves a markdown rule scope by clearing the targets the scope did not pick', function () {
    $this->actingAs(ownerUser());
    $rule = MarkdownRule::factory()->forCategory(Category::factory()->create())->create();

    Livewire::test(EditMarkdownRule::class, ['record' => $rule->getRouteKey()])
        ->fillForm(['scope' => 'type', 'applies_to_type' => 'closeout'])
        ->call('save')
        ->assertHasNoFormErrors();

    $rule->refresh();
    expect($rule->category_id)->toBeNull()
        ->and($rule->applies_to_type)->toBe('closeout');
});

it('places the catalog resources in the Catalog navigation group', function () {
    expect(MarkdownRuleResource::getNavigationGroup())->toBe('Catalog');
});
