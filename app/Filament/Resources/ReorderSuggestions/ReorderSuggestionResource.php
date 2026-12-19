<?php

namespace App\Filament\Resources\ReorderSuggestions;

use App\Filament\Resources\ReorderSuggestions\Pages\ListReorderSuggestions;
use App\Filament\Resources\ReorderSuggestions\Tables\ReorderSuggestionsTable;
use App\Models\ReorderSuggestion;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * The reorder list is generated each morning by GenerateReorderSuggestions. Rows are edited and turned into POs here.
 */
class ReorderSuggestionResource extends Resource
{
    protected static ?string $model = ReorderSuggestion::class;

    protected static ?string $modelLabel = 'reorder suggestion';

    protected static ?string $pluralModelLabel = 'reorder list';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|\UnitEnum|null $navigationGroup = 'Purchasing';

    public static function table(Table $table): Table
    {
        return ReorderSuggestionsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReorderSuggestions::route('/'),
        ];
    }
}
