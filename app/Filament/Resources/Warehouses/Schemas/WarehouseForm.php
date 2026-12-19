<?php

namespace App\Filament\Resources\Warehouses\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class WarehouseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Warehouse')->columns(2)->components([
                    TextInput::make('code')
                        ->required()
                        ->maxLength(32)
                        ->disabled(fn ($record): bool => $record !== null)
                        ->dehydrated(fn ($record): bool => $record === null)
                        ->helperText('Fixed once the warehouse exists: it prefixes every bin barcode.'),
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('timezone')->required()->maxLength(64)->placeholder('America/Los_Angeles'),
                    Toggle::make('is_active')->label('Active')->default(true),
                    Toggle::make('is_default')->label('Default warehouse')
                        ->helperText('Setting this clears the flag on the other warehouses.'),
                ]),
            ]);
    }
}
