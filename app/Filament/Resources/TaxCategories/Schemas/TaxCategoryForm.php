<?php

namespace App\Filament\Resources\TaxCategories\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class TaxCategoryForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Tax category')->columns(2)->components([
                    TextInput::make('code')->required()->maxLength(255)->unique(ignoreRecord: true),
                    TextInput::make('name')->required()->maxLength(255),
                    Toggle::make('is_taxable')->label('Taxable')->default(true),
                    TextInput::make('external_tax_code')
                        ->label('External tax code (Avalara / TaxJar)')
                        ->maxLength(255),
                ]),
            ]);
    }
}
