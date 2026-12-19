<?php

namespace App\Filament\Resources\StockCounts\Tables;

use App\Enums\StockCountState;
use App\Enums\StockCountType;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\StockCounts\StockCountResource;
use App\Models\StockCount;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockCountsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['warehouse']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Count #')->searchable()->sortable(),
                TextColumn::make('warehouse.name')->label('Warehouse')->searchable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('state')->badge(),
                TextColumn::make('scheduled_for')->label('Scheduled')->date()->sortable(),
                TextColumn::make('posted_at')->label('Posted')->dateTime()->placeholder('—'),
                TextColumn::make('total_variance_value_cents')
                    ->label('Variance value')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
            ])
            ->filters([
                SelectFilter::make('state')->options(StockCountState::class),
                SelectFilter::make('type')->options(StockCountType::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->recordUrl(fn (StockCount $record): string => StockCountResource::getUrl('view', ['record' => $record]));
    }
}
