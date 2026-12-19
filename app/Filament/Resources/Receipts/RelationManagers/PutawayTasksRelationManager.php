<?php

namespace App\Filament\Resources\Receipts\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Put-away tasks raised by this receipt. Completed and cancelled tasks stay listed.
 */
class PutawayTasksRelationManager extends RelationManager
{
    protected static string $relationship = 'putawayTasks';

    protected static ?string $title = 'Put-away';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'suggestedLocation', 'confirmedLocation', 'assignee']))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('product.sku')->label('SKU'),
                TextColumn::make('qty_base')->label('Pieces'),
                TextColumn::make('status')->badge(),
                TextColumn::make('suggestedLocation.code')->label('Suggested bin')->placeholder('—'),
                TextColumn::make('confirmedLocation.code')->label('Put away to')->placeholder('—'),
                TextColumn::make('assignee.name')->label('Assigned to')->placeholder('—'),
                TextColumn::make('completed_at')->label('Completed')->dateTime()->placeholder('—'),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
