<?php

namespace App\Filament\Resources\Recalls\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Every customer who received a recalled lot, with the quantity and the document it came on.
 */
class CustomersRelationManager extends RelationManager
{
    protected static string $relationship = 'customers';

    protected static ?string $title = 'Customers';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'lot']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('customer.display_name')->label('Customer')->searchable(),
                TextColumn::make('lot.lot_number')->label('Lot'),
                TextColumn::make('document_label')->label('Document'),
                TextColumn::make('qty_base')->label('Qty')->numeric(),
                TextColumn::make('shipped_at')->label('Shipped')->dateTime()->placeholder('—'),
                TextColumn::make('notified_at')->label('Notified')->dateTime()->placeholder('Not yet'),
            ])
            ->paginated([25, 50]);
    }
}
