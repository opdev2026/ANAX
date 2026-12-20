<?php

namespace App\Filament\Resources\Recalls;

use App\Filament\Resources\Recalls\Pages\CreateRecall;
use App\Filament\Resources\Recalls\Pages\ListRecalls;
use App\Filament\Resources\Recalls\Pages\ViewRecall;
use App\Filament\Resources\Recalls\RelationManagers\CustomersRelationManager;
use App\Filament\Resources\Recalls\Schemas\RecallForm;
use App\Filament\Resources\Recalls\Schemas\RecallInfolist;
use App\Filament\Resources\Recalls\Tables\RecallsTable;
use App\Models\Recall;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Product recalls: the lots, the customers who received them, holding their stock and notifying the customers.
 */
class RecallResource extends Resource
{
    protected static ?string $model = Recall::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedExclamationTriangle;

    protected static string|\UnitEnum|null $navigationGroup = 'Expiry & closeout';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'recall';

    protected static ?string $pluralModelLabel = 'recalls';

    public static function form(Schema $schema): Schema
    {
        return RecallForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return RecallInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return RecallsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['vendor', 'opener']);
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->can('view_any_recall') ?? false;
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->can('create_recall') ?? false;
    }

    public static function getRelations(): array
    {
        return [
            CustomersRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRecalls::route('/'),
            'create' => CreateRecall::route('/create'),
            'view' => ViewRecall::route('/{record}'),
        ];
    }
}
