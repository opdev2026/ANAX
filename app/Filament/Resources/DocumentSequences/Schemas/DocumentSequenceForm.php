<?php

namespace App\Filament\Resources\DocumentSequences\Schemas;

use App\Models\DocumentSequence;
use App\Services\Numbering\DocumentNumberService;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DocumentSequenceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Numbering')
                    ->columns(2)
                    ->components([
                        Placeholder::make('document_type_label')
                            ->label('Document type')
                            ->content(fn (?DocumentSequence $record): string => (string) $record?->document_type),
                        TextInput::make('number_preview')
                            ->label('Next number')
                            ->disabled()
                            ->dehydrated(false)
                            ->afterStateHydrated(fn (TextInput $component, ?DocumentSequence $record): TextInput => $component->state(
                                $record === null ? null : app(DocumentNumberService::class)->preview($record),
                            )),
                        TextInput::make('prefix')
                            ->required()
                            ->alphaNum()
                            ->maxLength(10)
                            ->afterStateUpdatedJs(fn (?DocumentSequence $record): string => self::previewJs($record)),
                        TextInput::make('padding')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(12)
                            ->required()
                            ->afterStateUpdatedJs(fn (?DocumentSequence $record): string => self::previewJs($record)),
                        Toggle::make('reset_yearly')->label('Restart numbering each year'),
                    ]),
            ]);
    }

    /**
     * Rebuilds the "Next number" preview in the browser as prefix or padding change (same format as DocumentNumberService).
     * Only integers from the server are embedded; user input is read through $get() as data.
     */
    private static function previewJs(?DocumentSequence $record): string
    {
        $service = app(DocumentNumberService::class);
        $year = (int) now()->year;
        $nextNumber = $record === null ? 1 : $service->nextNumberFor($record, $year);

        return <<<JS
            \$set('number_preview', String(\$get('prefix') ?? '') + '-{$year}-' + String({$nextNumber}).padStart(Math.min(Math.max(parseInt(\$get('padding')) || 1, 1), 12), '0'))
            JS;
    }
}
