<?php

namespace App\Filament\Resources\PurchaseOrders\RelationManagers;

use App\Filament\Resources\Receipts\ReceiptResource;
use App\Models\Receipt;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Receipts raised against this purchase order. Read only; open one to see its lines.
 */
class ReceiptsRelationManager extends RelationManager
{
    protected static string $relationship = 'receipts';

    protected static ?string $title = 'Receipts';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['receiver']))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('number')->label('Receipt #')->searchable(),
                TextColumn::make('state')->badge(),
                IconColumn::make('has_discrepancy')->label('Discrepancy')->boolean(),
                TextColumn::make('received_at')->label('Received')->dateTime(),
                TextColumn::make('receiver.name')->label('Received by')->placeholder('—'),
            ])
            ->recordUrl(fn (Receipt $record): string => ReceiptResource::getUrl('view', ['record' => $record]))
            ->recordActions([])
            ->toolbarActions([]);
    }
}
