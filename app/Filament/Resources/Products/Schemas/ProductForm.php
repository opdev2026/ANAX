<?php

namespace App\Filament\Resources\Products\Schemas;

use App\Enums\ProductType;
use App\Filament\Components\CategoryOptions;
use App\Filament\Components\MoneyInput;
use App\Filament\Components\ProductUnitsRepeater;
use App\Filament\Components\SlugField;
use App\Models\Product;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * Product form: tabs inside a one-column root. Fields a user may not change are disabled and not saved; the
 * cost tab exists only for view_cost.
 */
class ProductForm
{
    public static function configure(Schema $schema, bool $creating = false): Schema
    {
        $canEditCore = static fn (): bool => $creating
            ? (bool) auth()->user()?->can('create_product')
            : (bool) auth()->user()?->can('update_product');
        $canViewCost = static fn (): bool => (bool) auth()->user()?->can('view_cost');

        $core = static fn ($field) => $field->disabled(fn (): bool => ! $canEditCore())->dehydrated(fn (): bool => $canEditCore());

        $units = ProductUnitsRepeater::make($creating);

        if ($creating) {
            // CreateProduct saves the units itself, through ProductService, so the piece unit is never created twice.
            $units->saveRelationshipsUsing(fn (): null => null);
        }

        return $schema
            ->columns(1)
            ->components([
                Tabs::make('Product')->columnSpanFull()->tabs([
                    Tab::make('General')->schema([
                        Section::make('Identity')->columns(2)->components([
                            $core(TextInput::make('sku')->label('SKU')->required()->maxLength(255)->unique(ignoreRecord: true)),
                            $core(SlugField::autoFillFrom(TextInput::make('name')->required()->maxLength(255), $creating)),
                            $core(SlugField::slug()),
                            SlugField::companion(),
                            $core(Select::make('brand_id')
                                ->label('Brand')
                                ->relationship('brand', 'name')
                                ->searchable()
                                ->preload()
                                ->createOptionForm([
                                    TextInput::make('name')->required()->maxLength(255),
                                    TextInput::make('slug')->required()->maxLength(255)->unique('brands', 'slug'),
                                ])),
                            $core(Select::make('category_id')
                                ->label('Category')
                                ->options(fn (): array => CategoryOptions::for())
                                ->searchable()
                                ->required()),
                            $core(Select::make('tax_category_id')
                                ->label('Tax category')
                                ->relationship('taxCategory', 'name')
                                ->required()),
                            $core(Select::make('type')
                                ->label('Type')
                                ->options(ProductType::class)
                                ->default(ProductType::Regular->value)
                                ->required()),
                            Placeholder::make('status_label')
                                ->label('Status')
                                ->content(fn (?Product $record): string => $record?->status?->getLabel() ?? 'Draft')
                                ->helperText('Changed with the Activate, Deactivate and Discontinue actions.'),
                        ]),
                        Section::make('Description & images')->components([
                            $core(RichEditor::make('description')->columnSpanFull()),
                            SpatieMediaLibraryFileUpload::make('images')
                                ->label('Images')
                                ->collection('images')
                                ->image()
                                ->multiple()
                                ->reorderable()
                                ->disabled(fn (): bool => ! $canEditCore())
                                ->columnSpanFull(),
                        ]),
                    ]),
                    Tab::make('Tracking')->schema([
                        Section::make('Tracking')->columns(2)->components([
                            $core(Toggle::make('is_lot_tracked')->label('Lot tracked')),
                            $core(Toggle::make('is_expiry_tracked')->label('Expiry tracked')),
                            TextInput::make('min_shelf_life_days')
                                ->label('Minimum shelf life (days)')
                                ->numeric()
                                ->minValue(0)
                                ->visibleJs("\$get('is_expiry_tracked')")
                                ->disabled(fn (): bool => ! $canEditCore())
                                ->dehydrated(fn (Get $get): bool => $canEditCore() && (bool) $get('is_expiry_tracked')),
                            $core(Toggle::make('has_variants')->label('Has variants')),
                            $core(Toggle::make('is_sold_as_is')->label('Sold as is (closeout)')),
                            $core(Toggle::make('is_returnable')->label('Returnable')),
                        ]),
                    ]),
                    Tab::make('Units & barcodes')->schema([
                        Section::make('Units & barcodes')->components([$units]),
                        Section::make('Logistics')->columns(4)->components([
                            TextInput::make('weight_lb')->label('Weight (lb, base unit)')->numeric()->minValue(0),
                            TextInput::make('length_in')->label('Length (in)')->numeric()->minValue(0),
                            TextInput::make('width_in')->label('Width (in)')->numeric()->minValue(0),
                            TextInput::make('height_in')->label('Height (in)')->numeric()->minValue(0),
                        ]),
                        Section::make('Variant attributes')
                            ->visibleJs("\$get('has_variants')")
                            ->components([
                                Repeater::make('variantAttributes')
                                    ->relationship()
                                    ->label('Attributes (Size, Color, Style)')
                                    ->columns(2)
                                    ->defaultItems(0)
                                    ->addActionLabel('Add attribute')
                                    ->visibleJs("\$get('has_variants')")
                                    ->dehydrated(fn (Get $get): bool => (bool) $get('has_variants'))
                                    ->schema([
                                        TextInput::make('name')->required()->maxLength(255),
                                        TagsInput::make('values')->required()->placeholder('Add a value and press Enter'),
                                    ]),
                            ]),
                    ]),
                    Tab::make('Cost & margins')
                        ->visible(fn (): bool => $canViewCost())
                        ->schema([
                            Section::make('Cost & margins')->columns(2)->components([
                                MoneyInput::make('standard_cost_cents')->label('Standard cost')->helperText('Used until vendor costs are entered (Phase 03).')
                                    ->dehydrated(fn (): bool => $canViewCost()),
                                MoneyInput::make('average_cost_cents')->label('Average cost (maintained by inventory)')->disabled()->dehydrated(false),
                                MoneyInput::make('last_cost_cents')->label('Last cost (maintained by receiving)')->disabled()->dehydrated(false),
                                MoneyInput::make('min_price_cents')->label('Minimum selling price (per base unit)')
                                    ->dehydrated(fn (): bool => $canViewCost()),
                                TextInput::make('min_margin_percent')->label('Minimum margin')->suffix('%')->numeric()->minValue(0)->maxValue(100)
                                    ->dehydrated(fn (): bool => $canViewCost()),
                            ]),
                        ]),
                    Tab::make('Replenishment')->schema([
                        Section::make('Replenishment')->columns(2)->components([
                            $core(TextInput::make('reorder_point_qty')->label('Reorder point (base units)')->numeric()->minValue(0)),
                            $core(TextInput::make('max_stock_qty')->label('Max stock (base units)')->numeric()->minValue(0)),
                            $core(TextInput::make('storage_notes')->label('Storage notes')->columnSpanFull()),
                        ]),
                    ]),
                    Tab::make('Web & compliance')->schema([
                        Section::make('Web')->components([
                            $core(Toggle::make('is_web_enabled')->label('Show on storefront')),
                        ]),
                        Section::make('Compliance')->columns(2)->components([
                            $core(TextInput::make('country_of_origin')->label('Country of origin')->maxLength(255)),
                            $core(TextInput::make('hs_code')->label('HS code')->maxLength(255)),
                            $core(TextInput::make('vendor_part_number')->label('Vendor part number')->maxLength(255)),
                        ]),
                    ]),
                ]),
            ]);
    }
}
