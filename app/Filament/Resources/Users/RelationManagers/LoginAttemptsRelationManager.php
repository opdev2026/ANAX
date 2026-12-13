<?php

namespace App\Filament\Resources\Users\RelationManagers;

use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LoginAttemptsRelationManager extends RelationManager
{
    protected static string $relationship = 'loginAttempts';

    protected static ?string $title = 'Sign-in attempts';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('email')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('created_at')->label('When')->dateTime()->sortable(),
                IconColumn::make('succeeded')->boolean(),
                TextColumn::make('ip')->label('IP address'),
                TextColumn::make('user_agent')->label('Browser')->limit(60),
            ])
            ->defaultSort('id', 'desc');
    }
}
