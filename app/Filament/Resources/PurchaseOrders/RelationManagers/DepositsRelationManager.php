<?php

namespace App\Filament\Resources\PurchaseOrders\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DepositsRelationManager extends RelationManager
{
    protected static string $relationship = 'deposits';

    protected static ?string $title = 'Deposits';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('number')->label('Deposit #'),
                TextColumn::make('amount_cents')->label('Amount')->money('USD', divideBy: 100),
                TextColumn::make('applied_cents')->label('Applied')->money('USD', divideBy: 100),
                TextColumn::make('paid_on')->date(),
                TextColumn::make('method')->badge(),
                TextColumn::make('reference')->placeholder('—'),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }
}
