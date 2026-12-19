<?php

namespace App\Filament\Resources\Warehouses\RelationManagers;

use App\Enums\LocationType;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ZonesRelationManager extends RelationManager
{
    protected static string $relationship = 'zones';

    protected static ?string $title = 'Zones';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('code')->sortable(),
                TextColumn::make('name'),
                TextColumn::make('type')->badge(),
                IconColumn::make('is_frozen')->label('Frozen')->boolean(),
            ])
            ->headerActions([
                CreateAction::make()
                    ->schema([
                        TextInput::make('code')->required()->maxLength(32),
                        TextInput::make('name')->required()->maxLength(255),
                        Select::make('type')->options(LocationType::class)->required(),
                        Toggle::make('is_frozen')->label('Frozen'),
                    ]),
            ])
            ->recordActions([
                EditAction::make()
                    ->schema([
                        TextInput::make('name')->required()->maxLength(255),
                        Select::make('type')->options(LocationType::class)->required(),
                        Toggle::make('is_frozen')->label('Frozen'),
                    ]),
            ]);
    }
}
