<?php

namespace App\Filament\Resources\PurchaseOrders\RelationManagers;

use App\Models\PurchaseOrderRevision;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Every saved revision keeps a snapshot of the order before the change. The reason is always visible; the snapshot
 * holds costs, so it is only shown to users with view_cost.
 */
class RevisionsRelationManager extends RelationManager
{
    protected static string $relationship = 'revisions';

    protected static ?string $title = 'Revisions';

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('revision')->sortable(),
                TextColumn::make('reason')->wrap(),
                TextColumn::make('total_cents')->label('Total before')
                    ->state(fn (PurchaseOrderRevision $record): ?int => $record->snapshot['header']['total_cents'] ?? null)
                    ->money('USD', divideBy: 100)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                TextColumn::make('created_at')->label('Saved')->dateTime(),
            ])
            ->defaultSort('id', 'desc')
            ->recordActions([])
            ->toolbarActions([]);
    }
}
