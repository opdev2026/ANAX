<?php

namespace App\Filament\Resources\MarkdownRules\Schemas;

use App\Enums\MarkdownTrigger;
use App\Filament\Components\CategoryOptions;
use App\Models\Product;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

/**
 * A rule applies to one scope: a category, a single product, or a product type. The scope picker is not a
 * column: it is derived from the saved columns when the form loads, and only the matching target is saved.
 */
class MarkdownRuleForm
{
    public const string SCOPE_CATEGORY = 'category';

    public const string SCOPE_PRODUCT = 'product';

    public const string SCOPE_TYPE = 'type';

    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Rule')->columns(2)->components([
                    TextInput::make('name')->required()->maxLength(255),
                    Select::make('scope')
                        ->label('Applies to')
                        ->options([
                            self::SCOPE_CATEGORY => 'A category',
                            self::SCOPE_PRODUCT => 'A single product',
                            self::SCOPE_TYPE => 'Product type (regular / closeout)',
                        ])
                        ->default(self::SCOPE_CATEGORY)
                        ->required(),
                    Select::make('category_id')
                        ->label('Category')
                        ->options(fn (): array => CategoryOptions::for())
                        ->searchable()
                        ->visibleJs("\$get('scope') === '".self::SCOPE_CATEGORY."'")
                        ->required(fn (Get $get): bool => $get('scope') === self::SCOPE_CATEGORY)
                        ->dehydrated(fn (Get $get): bool => $get('scope') === self::SCOPE_CATEGORY),
                    Select::make('product_id')
                        ->label('Product')
                        ->searchable()
                        ->visibleJs("\$get('scope') === '".self::SCOPE_PRODUCT."'")
                        ->getSearchResultsUsing(fn (string $search): array => Product::query()
                            ->where(fn ($match) => $match->where('sku', 'like', "%{$search}%")->orWhere('name', 'like', "%{$search}%"))
                            ->orderBy('sku')
                            ->limit(50)
                            ->get()
                            ->mapWithKeys(fn (Product $product): array => [$product->getKey() => "{$product->sku} {$product->name}"])
                            ->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => Product::query()->whereKey($value)->value('sku'))
                        ->required(fn (Get $get): bool => $get('scope') === self::SCOPE_PRODUCT)
                        ->dehydrated(fn (Get $get): bool => $get('scope') === self::SCOPE_PRODUCT),
                    Select::make('applies_to_type')
                        ->label('Product type')
                        ->options([
                            'regular' => 'Regular',
                            'closeout' => 'Closeout',
                        ])
                        ->visibleJs("\$get('scope') === '".self::SCOPE_TYPE."'")
                        ->required(fn (Get $get): bool => $get('scope') === self::SCOPE_TYPE)
                        ->dehydrated(fn (Get $get): bool => $get('scope') === self::SCOPE_TYPE),
                ]),
                Section::make('Trigger & discount')->columns(2)->components([
                    Select::make('trigger')->label('Trigger')->options(MarkdownTrigger::class)->required(),
                    TextInput::make('threshold_days')->label('After (days)')->numeric()->minValue(1)->required(),
                    TextInput::make('discount_percent')->label('Discount')->suffix('%')->numeric()->minValue(0)->maxValue(100)->required(),
                    Toggle::make('move_to_closeout')->label('Move to closeout when triggered'),
                    Toggle::make('is_active')->label('Active')->default(true),
                ]),
            ]);
    }
}
