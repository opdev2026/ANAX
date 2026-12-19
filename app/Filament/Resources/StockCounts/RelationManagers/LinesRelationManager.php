<?php

namespace App\Filament\Resources\StockCounts\RelationManagers;

use App\Filament\Components\MoneyInput;
use App\Filament\Resources\StockCounts\Actions\StockCountActions;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Count lines for managers: expected quantity, counted quantity, variance and cost. Counters never see this table: they use
 * the warehouse count sheet, which shows no expected quantity.
 */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Count lines';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['stockCount', 'product', 'location', 'lot', 'pallet', 'reasonCode', 'counter', 'recountAssignee']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('product.sku')->label('SKU')->searchable(),
                TextColumn::make('location.code')->label('Bin')->searchable(),
                TextColumn::make('lot.lot_number')->label('Lot')->placeholder('—'),
                TextColumn::make('pallet.code')->label('Pallet')->placeholder('—'),
                TextColumn::make('expected_qty')->label('Expected'),
                TextColumn::make('counted_qty')->label('Counted')->placeholder('—'),
                TextColumn::make('final_qty')->label('Final')->placeholder('—'),
                TextColumn::make('variance_qty')->label('Variance')->placeholder('—'),
                TextColumn::make('status')->badge(),
                TextColumn::make('counter.name')->label('Counted by')->placeholder('—'),
                TextColumn::make('recountAssignee.name')->label('Recount by')->placeholder('—'),
                TextColumn::make('reasonCode.name')->label('Reason')->placeholder('—'),
                TextColumn::make('unit_cost_cents')
                    ->label('Unit cost')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                TextColumn::make('variance_value_cents')
                    ->label('Variance value')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
            ])
            ->recordActions([
                StockCountActions::requestRecount(),
                StockCountActions::acceptCount(),
                StockCountActions::setLineReason(),
            ]);
    }

    /**
     * Expected quantities are a manager's view: a counter who can only record counts never gets this tab.
     */
    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return (bool) auth()->user()?->can('start_stock_count');
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
