<?php

namespace App\Filament\Resources\StockAdjustments\Tables;

use App\Enums\AdjustmentState;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\StockAdjustments\Actions\StockAdjustmentActions;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Models\StockAdjustment;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StockAdjustmentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'warehouse',
                'requester',
                'approvalRequests' => fn ($requests) => $requests->pending(),
            ]))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Adjustment #')->searchable()->sortable(),
                TextColumn::make('warehouse.name')->label('Warehouse'),
                TextColumn::make('state')->badge(),
                TextColumn::make('requester.name')->label('Requested by')->placeholder('—'),
                TextColumn::make('total_value_cents')
                    ->label('Value (absolute)')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                TextColumn::make('posted_at')->label('Posted')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('state')->options(AdjustmentState::class),
            ])
            ->recordActions([
                ViewAction::make(),
                StockAdjustmentActions::submit(),
                StockAdjustmentActions::approve(),
                StockAdjustmentActions::reject(),
            ])
            ->recordUrl(fn (StockAdjustment $record): string => StockAdjustmentResource::getUrl('view', ['record' => $record]));
    }
}
