<?php

namespace App\Filament\Resources\VendorDeposits\Tables;

use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class VendorDepositsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('number')->label('Deposit #')->searchable(),
                TextColumn::make('vendor.legal_name')->label('Vendor')->searchable(),
                TextColumn::make('purchaseOrder.number')->label('PO #')->placeholder('—'),
                TextColumn::make('amount_cents')->label('Amount')->money('USD', divideBy: 100),
                TextColumn::make('applied_cents')->label('Applied')->money('USD', divideBy: 100),
                TextColumn::make('paid_on')->date(),
                TextColumn::make('method')->badge(),
                TextColumn::make('reference')->placeholder('—'),
            ])
            ->defaultSort('id', 'desc');
    }
}
