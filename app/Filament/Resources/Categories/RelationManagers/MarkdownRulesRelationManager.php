<?php

namespace App\Filament\Resources\Categories\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MarkdownRulesRelationManager extends RelationManager
{
    protected static string $relationship = 'markdownRules';

    protected static ?string $title = 'Markdown rules';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name'),
                TextColumn::make('trigger')->badge(),
                TextColumn::make('threshold_days')->label('Days'),
                TextColumn::make('discount_percent')->label('Discount %'),
                IconColumn::make('is_active')->label('Active')->boolean(),
            ])
            ->defaultSort('id', 'desc');
    }
}
