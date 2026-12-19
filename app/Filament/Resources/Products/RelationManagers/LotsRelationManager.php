<?php

namespace App\Filament\Resources\Products\RelationManagers;

use App\Filament\Resources\Lots\LotResource;
use App\Models\Lot;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Lots of one product, read-only. Holds and expiry corrections are on the lot page.
 */
class LotsRelationManager extends RelationManager
{
    protected static string $relationship = 'lots';

    protected static ?string $title = 'Lots';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('lot_number')->label('Lot')->searchable(),
                TextColumn::make('stage')->badge(),
                IconColumn::make('is_on_hold')->label('On hold')->boolean(),
                TextColumn::make('expires_on')->label('Expires')->date()->placeholder('No expiry'),
                TextColumn::make('received_at')->label('Received')->dateTime(),
            ])
            ->recordUrl(fn (Lot $record): string => LotResource::getUrl('view', ['record' => $record]))
            ->paginated(false);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
