<?php

namespace App\Filament\Resources\Brands\Schemas;

use App\Filament\Components\SlugField;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BrandForm
{
    public static function configure(Schema $schema): Schema
    {
        $creating = $schema->getOperation() === 'create';

        return $schema
            ->columns(1)
            ->components([
                Section::make('Brand')->columns(2)->components([
                    SlugField::autoFillFrom(TextInput::make('name')->required()->maxLength(255), $creating),
                    SlugField::slug(),
                    SlugField::companion(),
                    Toggle::make('is_web_visible')->label('Visible on storefront')->default(true),
                    SpatieMediaLibraryFileUpload::make('logo')
                        ->collection('logo')
                        ->image()
                        ->maxFiles(1)
                        ->columnSpanFull(),
                ]),
            ]);
    }
}
