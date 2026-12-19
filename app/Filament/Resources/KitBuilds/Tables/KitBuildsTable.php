<?php

namespace App\Filament\Resources\KitBuilds\Tables;

use App\Enums\KitBuildType;
use App\Filament\Components\MoneyInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class KitBuildsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Kit build #')->searchable()->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('state')->badge(),
                TextColumn::make('kitProduct.sku')->label('Kit SKU')->searchable(),
                TextColumn::make('qty')->label('Kits'),
                TextColumn::make('warehouse.name')->label('Warehouse'),
                TextColumn::make('location.code')->label('Bin'),
                TextColumn::make('kitLot.lot_number')->label('Kit lot')->placeholder('—'),
                TextColumn::make('user.name')->label('By')->placeholder('—'),
                TextColumn::make('total_cost_cents')
                    ->label('Cost')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                TextColumn::make('posted_at')->label('Posted')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('type')->options(KitBuildType::class),
            ]);
    }
}
