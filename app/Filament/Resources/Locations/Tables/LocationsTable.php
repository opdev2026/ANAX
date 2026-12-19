<?php

namespace App\Filament\Resources\Locations\Tables;

use App\Enums\LocationType;
use App\Filament\Resources\Locations\Actions\LocationActions;
use App\Services\Inventory\WarehouseAccessService;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LocationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(function (Builder $query): Builder {
                $user = auth()->user();

                return app(WarehouseAccessService::class)
                    ->scopeToVisibleWarehouses($query->with(['warehouse', 'zone']), $user);
            })
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('warehouse.code')->label('Warehouse'),
                TextColumn::make('zone.code')->label('Zone')->placeholder('—'),
                TextColumn::make('type')->badge(),
                TextColumn::make('allowed_status')->label('Accepts')->badge(),
                IconColumn::make('is_pick_face')->label('Pick face')->boolean(),
                IconColumn::make('is_frozen')->label('Frozen')->boolean(),
                IconColumn::make('is_system')->label('System')->boolean(),
            ])
            ->filters([
                SelectFilter::make('warehouse_id')->label('Warehouse')
                    ->relationship('warehouse', 'code'),
                SelectFilter::make('type')->options(LocationType::class),
            ])
            ->recordActions([
                LocationActions::freeze(),
                LocationActions::unfreeze(),
                EditAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
