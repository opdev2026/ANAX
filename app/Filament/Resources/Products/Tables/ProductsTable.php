<?php

namespace App\Filament\Resources\Products\Tables;

use App\Enums\ProductStatus;
use App\Enums\ProductType;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\Products\Actions\ProductActions;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\SpatieMediaLibraryImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ProductsTable
{
    public static function configure(Table $table): Table
    {
        $canViewCost = fn (): bool => (bool) auth()->user()?->can('view_cost');

        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('available_stock_qty')->label('Available')->numeric(decimalPlaces: 2)->sortable(),
                SpatieMediaLibraryImageColumn::make('images')
                    ->label('Image')
                    ->collection('images')
                    ->circular(),
                TextColumn::make('sku')->label('SKU')->searchable()->sortable()->copyable(),
                TextColumn::make('name')->searchable()->sortable()->limit(40),
                TextColumn::make('brand.name')->label('Brand')->placeholder('—'),
                TextColumn::make('category.name')->label('Category')->placeholder('—'),
                TextColumn::make('type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('retail_price_cents')
                    ->label('Retail price')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('retail_price_cents', $direction)),
                TextColumn::make('standard_cost_cents')
                    ->label('Cost')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible($canViewCost),
                IconColumn::make('is_web_enabled')->label('Web')->boolean(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label('Category')->relationship('category', 'name')->searchable()->preload(),
                SelectFilter::make('brand_id')->label('Brand')->relationship('brand', 'name')->searchable()->preload(),
                SelectFilter::make('type')->options(ProductType::class),
                SelectFilter::make('status')->options(ProductStatus::class),
                TernaryFilter::make('is_lot_tracked')->label('Lot tracked'),
                TernaryFilter::make('is_web_enabled')->label('Web enabled'),
            ])
            ->searchUsing(fn (Builder $query, string $search): Builder => $query->search($search))
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ProductActions::activate(),
                ProductActions::deactivate(),
                ProductActions::discontinue(),
            ])
            ->defaultSort('id', 'desc');
    }
}
