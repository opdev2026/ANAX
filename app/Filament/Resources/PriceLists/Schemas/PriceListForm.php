<?php

namespace App\Filament\Resources\PriceLists\Schemas;

use App\Enums\PriceListType;
use App\Models\PriceList;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class PriceListForm
{
    public static function configure(Schema $schema): Schema
    {
        $isCustomer = static fn (Get $get): bool => self::typeValue($get('type')) === PriceListType::Customer->value;

        return $schema
            ->columns(1)
            ->components([
                Section::make('Price list')->columns(2)->components([
                    TextInput::make('name')->required()->maxLength(255),
                    Select::make('type')->label('Type')->options(PriceListType::class)->required(),
                    TextInput::make('customer_id')
                        ->label('Customer ID')
                        ->helperText('Customer picker arrives with customers (Phase 03).')
                        ->numeric()
                        ->minValue(1)
                        ->visibleJs("\$get('type') === '".PriceListType::Customer->value."'")
                        ->required(fn (Get $get): bool => $isCustomer($get))
                        ->dehydrated(fn (Get $get): bool => $isCustomer($get)),
                    Select::make('parent_price_list_id')
                        ->label('Falls back to')
                        ->helperText('Used when this list has no price for a product.')
                        ->options(fn (?PriceList $record): array => PriceList::query()
                            ->when($record !== null, fn ($query) => $query->whereNot('id', $record?->getKey()))
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all())
                        ->searchable()
                        ->placeholder('None'),
                    Toggle::make('is_tax_inclusive')->label('Prices include tax'),
                    Toggle::make('is_active')->label('Active')->default(true),
                ]),
            ]);
    }

    /**
     * The type as a plain string, whether the state arrives as the enum or its value.
     */
    public static function typeValue(mixed $state): ?string
    {
        if ($state instanceof BackedEnum) {
            return (string) $state->value;
        }

        return $state === null ? null : (string) $state;
    }
}
