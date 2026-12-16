<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Resources\Products\Actions\ProductActions;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Rules\UniqueBarcode;
use App\Services\Catalog\ProductService;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class VariantsRelationManager extends RelationManager
{
    protected static string $relationship = 'variants';

    protected static ?string $title = 'Variants';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Product && $ownerRecord->has_variants;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('barcodes'))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('sku')->label('SKU')->searchable()->copyable(),
                TextColumn::make('attributes_summary')
                    ->label('Attributes')
                    ->state(fn (ProductVariant $record): string => collect($record->attribute_values ?? [])
                        ->map(fn (mixed $value, string $name): string => "{$name}: {$value}")
                        ->implode(', ')),
                TextColumn::make('barcode')
                    ->state(fn (ProductVariant $record): ?string => $record->barcodes->first()?->barcode)
                    ->placeholder('—'),
                ToggleColumn::make('is_active')->label('Active')->disabled(fn (): bool => ! (bool) auth()->user()?->can('update_product')),
            ])
            ->headerActions([
                ProductActions::generateVariants(),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (): bool => (bool) auth()->user()?->can('update_product'))
                    ->schema([
                        TextInput::make('sku')
                            ->label('SKU')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('barcode')
                            ->label('Barcode (base unit)')
                            ->maxLength(255)
                            ->rule(fn (ProductVariant $record): UniqueBarcode => new UniqueBarcode($record->barcodes->first()?->getKey())),
                        Toggle::make('is_active')->label('Active'),
                    ])
                    ->mutateRecordDataUsing(fn (array $data, ProductVariant $record): array => [
                        ...$data,
                        'barcode' => $record->barcodes->first()?->barcode,
                    ])
                    ->using(function (ProductVariant $record, array $data, ProductService $products): ProductVariant {
                        $record->forceFill([
                            'sku' => $data['sku'],
                            'is_active' => (bool) $data['is_active'],
                        ])->save();

                        $products->assignVariantBarcode($record->refresh(), filled($data['barcode'] ?? null) ? $data['barcode'] : null);

                        return $record;
                    }),
            ])
            ->defaultSort('id', 'desc');
    }

    protected function canCreate(): bool
    {
        return false;
    }

    protected function canDelete(Model $record): bool
    {
        return false;
    }
}
