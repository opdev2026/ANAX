<?php

namespace App\Filament\Resources\UnitsOfMeasure\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class UnitsOfMeasureTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('code')->badge()->sortable(),
                TextColumn::make('name')->searchable(),
                TextColumn::make('abbreviation'),
                IconColumn::make('is_base')->label('Base')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
