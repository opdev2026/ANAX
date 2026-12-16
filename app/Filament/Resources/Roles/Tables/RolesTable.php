<?php

namespace App\Filament\Resources\Roles\Tables;

use App\Filament\Resources\Roles\Actions\DuplicateRoleAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class RolesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('name')->label('Key')->searchable()->sortable(),
                TextColumn::make('description')->limit(60)->searchable(),
                IconColumn::make('alert_on_new_device')->label('New-device alert')->boolean(),
                IconColumn::make('is_system')->label('System')->boolean(),
                TextColumn::make('permissions_count')->label('Permissions')->counts('permissions'),
                TextColumn::make('users_count')->label('Users')->counts('users'),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                DuplicateRoleAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
