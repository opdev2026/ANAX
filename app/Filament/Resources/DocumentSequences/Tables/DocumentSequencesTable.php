<?php

namespace App\Filament\Resources\DocumentSequences\Tables;

use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class DocumentSequencesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('document_type')->searchable(),
                TextColumn::make('prefix'),
                TextColumn::make('next_number')->label('Next number'),
                TextColumn::make('padding'),
                IconColumn::make('reset_yearly')->label('Yearly reset')->boolean(),
                TextColumn::make('current_year')->label('Year'),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
