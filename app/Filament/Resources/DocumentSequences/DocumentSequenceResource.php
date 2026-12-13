<?php

namespace App\Filament\Resources\DocumentSequences;

use App\Filament\Resources\DocumentSequences\Pages\EditDocumentSequence;
use App\Filament\Resources\DocumentSequences\Pages\ListDocumentSequences;
use App\Filament\Resources\DocumentSequences\Schemas\DocumentSequenceForm;
use App\Filament\Resources\DocumentSequences\Tables\DocumentSequencesTable;
use App\Models\DocumentSequence;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class DocumentSequenceResource extends Resource
{
    protected static ?string $model = DocumentSequence::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHashtag;

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    protected static ?string $recordTitleAttribute = 'document_type';

    public static function form(Schema $schema): Schema
    {
        return DocumentSequenceForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DocumentSequencesTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDocumentSequences::route('/'),
            'edit' => EditDocumentSequence::route('/{record}/edit'),
        ];
    }
}
