<?php

namespace App\Filament\Resources\Disposals;

use App\Filament\Resources\Disposals\Pages\CreateDisposal;
use App\Filament\Resources\Disposals\Pages\ListDisposals;
use App\Filament\Resources\Disposals\Pages\ViewDisposal;
use App\Filament\Resources\Disposals\RelationManagers\LinesRelationManager;
use App\Filament\Resources\Disposals\Schemas\DisposalForm;
use App\Filament\Resources\Disposals\Schemas\DisposalInfolist;
use App\Filament\Resources\Disposals\Tables\DisposalsTable;
use App\Models\Disposal;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Disposals, samples, donations and internal use. Each is approved before its stock leaves; the value goes to the reason's
 * GL account in Phase 13.
 */
class DisposalResource extends Resource
{
    protected static ?string $model = Disposal::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrash;

    protected static string|\UnitEnum|null $navigationGroup = 'Inventory control';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'disposal';

    protected static ?string $pluralModelLabel = 'disposals';

    public static function form(Schema $schema): Schema
    {
        return DisposalForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return DisposalInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return DisposalsTable::configure($table);
    }

    /**
     * The pending approval is loaded with the record, so Approve and Reject on the view page add no queries.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with([
            'warehouse',
            'reasonCode',
            'requester',
            'approvalRequests' => fn ($requests) => $requests->pending(),
        ]);
    }

    public static function getRelations(): array
    {
        return [
            LinesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListDisposals::route('/'),
            'create' => CreateDisposal::route('/create'),
            'view' => ViewDisposal::route('/{record}'),
        ];
    }
}
