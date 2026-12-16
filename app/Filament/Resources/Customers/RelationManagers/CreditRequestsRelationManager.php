<?php

namespace App\Filament\Resources\Customers\RelationManagers;

use App\Filament\Components\MoneyInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class CreditRequestsRelationManager extends RelationManager
{
    protected static string $relationship = 'creditRequests';

    protected static ?string $title = 'Credit requests';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('requested_limit_cents')->label('Requested limit')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                TextColumn::make('requestedPaymentTerm.name')->label('Requested terms'),
                TextColumn::make('status')->badge(),
                TextColumn::make('decision_reason')->label('Decision')->limit(60),
                TextColumn::make('created_at')->dateTime(),
            ])
            ->defaultSort('id', 'desc');
    }
}
