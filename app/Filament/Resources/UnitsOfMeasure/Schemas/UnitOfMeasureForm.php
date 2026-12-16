<?php

namespace App\Filament\Resources\UnitsOfMeasure\Schemas;

use App\Enums\UnitCode;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UnitOfMeasureForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Unit of measure')->columns(2)->components([
                    Select::make('code')->label('Code')->options(UnitCode::class)->required()->unique(ignoreRecord: true),
                    TextInput::make('name')->required()->maxLength(255),
                    TextInput::make('abbreviation')->maxLength(255),
                    Toggle::make('is_base')
                        ->label('Base unit (every product has one, factor 1)')
                        ->helperText('Only one unit of measure should be the base unit.'),
                ]),
            ]);
    }
}
