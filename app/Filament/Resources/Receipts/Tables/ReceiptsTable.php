<?php

namespace App\Filament\Resources\Receipts\Tables;

use App\Enums\ReceiptState;
use App\Filament\Resources\Receipts\ReceiptResource;
use App\Models\Receipt;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ReceiptsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['purchaseOrder', 'vendor', 'receiver']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Receipt #')->searchable()->sortable(),
                TextColumn::make('purchaseOrder.number')->label('PO #')->searchable(),
                TextColumn::make('vendor.legal_name')->label('Vendor')->searchable(),
                TextColumn::make('state')->badge(),
                IconColumn::make('has_discrepancy')->label('Discrepancy')->boolean(),
                TextColumn::make('received_at')->label('Received')->dateTime()->sortable(),
                TextColumn::make('receiver.name')->label('Received by')->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('state')->options(ReceiptState::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->recordUrl(fn (Receipt $record): string => ReceiptResource::getUrl('view', ['record' => $record]));
    }
}
