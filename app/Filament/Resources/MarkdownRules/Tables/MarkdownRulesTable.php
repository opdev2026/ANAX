<?php

namespace App\Filament\Resources\MarkdownRules\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class MarkdownRulesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['category', 'product']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('scope')
                    ->state(fn ($record): string => $record->product?->sku
                        ? 'Product '.$record->product->sku
                        : ($record->category ? 'Category '.$record->category->name : 'Type '.($record->applies_to_type ?? 'all'))),
                TextColumn::make('trigger')->badge(),
                TextColumn::make('threshold_days')->label('After (days)')->sortable(),
                TextColumn::make('discount_percent')->label('Discount %'),
                IconColumn::make('move_to_closeout')->label('To closeout')->boolean(),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
