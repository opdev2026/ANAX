<?php

namespace App\Filament\Resources\Lots\Tables;

use App\Enums\LotStage;
use App\Filament\Resources\Lots\Actions\LotActions;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LotsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('lot_number')->label('Lot')->searchable()->sortable(),
                TextColumn::make('product.sku')->label('SKU')->searchable(),
                TextColumn::make('product.name')->label('Product'),
                TextColumn::make('stage')->badge(),
                IconColumn::make('is_on_hold')->label('On hold')->boolean(),
                TextColumn::make('expires_on')->label('Expires')->date()->sortable()->placeholder('No expiry'),
                TextColumn::make('received_at')->label('Received')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('stage')->options(LotStage::class),
            ])
            ->recordActions([
                ViewAction::make(),
                LotActions::placeOnHold(),
                LotActions::releaseHold(),
            ]);
    }
}
