<?php

namespace App\Filament\Resources\PriceLists\Schemas;

use App\Enums\PriceListType;
use App\Models\Customer;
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
                    Select::make('customer_id')
                        ->label('Customer')
                        ->searchable()
                        ->getSearchResultsUsing(fn (string $search): array => Customer::query()
                            ->visibleTo(auth()->user())
                            ->search($search)
                            ->orderBy('display_name')
                            ->limit(50)
                            ->pluck('display_name', 'id')
                            ->all())
                        ->getOptionLabelUsing(fn (mixed $value): ?string => Customer::query()->visibleTo(auth()->user())->whereKey($value)->value('display_name'))
                        ->options(fn (): array => Customer::query()
                            ->visibleTo(auth()->user())
                            ->orderBy('display_name')
                            ->limit(50)
                            ->pluck('display_name', 'id')
                            ->all())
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
