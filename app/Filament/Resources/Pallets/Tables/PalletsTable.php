<?php

namespace App\Filament\Resources\Pallets\Tables;

use App\Enums\PalletStatus;
use App\Filament\Resources\Pallets\Actions\PalletActions;
use App\Services\Inventory\WarehouseAccessService;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PalletsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => app(WarehouseAccessService::class)
                ->scopeToVisibleWarehouses($query->with(['warehouse', 'location']), auth()->user()))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('warehouse.code')->label('Warehouse'),
                TextColumn::make('location.code')->label('Location')->placeholder('Not placed'),
                TextColumn::make('status')->badge(),
                IconColumn::make('is_mixed')->label('Mixed')->boolean(),
            ])
            ->filters([
                SelectFilter::make('status')->options(PalletStatus::class),
            ])
            ->recordActions([
                ViewAction::make(),
                PalletActions::move(),
                PalletActions::dissolve(),
            ]);
    }
}
