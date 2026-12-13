<?php

namespace App\Filament\Resources\ApprovalDelegations\Tables;

use App\Models\ApprovalDelegation;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ApprovalDelegationsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('delegator.name')->label('Delegator')->searchable(),
                TextColumn::make('delegate.name')->label('Delegate')->searchable(),
                TextColumn::make('starts_at')->dateTime()->sortable(),
                TextColumn::make('ends_at')->dateTime()->sortable(),
                TextColumn::make('rule_keys')
                    ->label('Rules')
                    ->formatStateUsing(fn (?array $state): string => blank($state) ? 'All rules' : implode(', ', $state)),
                IconColumn::make('active')
                    ->boolean()
                    ->state(fn (ApprovalDelegation $record): bool => $record->starts_at->lte(now()) && $record->ends_at->gte(now())),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
