<?php

namespace App\Filament\Resources\ApprovalDelegations;

use App\Filament\Resources\ApprovalDelegations\Pages\CreateApprovalDelegation;
use App\Filament\Resources\ApprovalDelegations\Pages\EditApprovalDelegation;
use App\Filament\Resources\ApprovalDelegations\Pages\ListApprovalDelegations;
use App\Filament\Resources\ApprovalDelegations\Schemas\ApprovalDelegationForm;
use App\Filament\Resources\ApprovalDelegations\Tables\ApprovalDelegationsTable;
use App\Models\ApprovalDelegation;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ApprovalDelegationResource extends Resource
{
    protected static ?string $model = ApprovalDelegation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Approvals';

    protected static ?string $recordTitleAttribute = 'id';

    public static function form(Schema $schema): Schema
    {
        return ApprovalDelegationForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ApprovalDelegationsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApprovalDelegations::route('/'),
            'create' => CreateApprovalDelegation::route('/create'),
            'edit' => EditApprovalDelegation::route('/{record}/edit'),
        ];
    }

    /**
     * Owners see every delegation; everyone else sees only the ones they gave.
     */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with(['delegator', 'delegate']);

        $user = auth()->user();

        if ($user instanceof User && ! $user->can('manage_approval_delegations')) {
            $query->where('delegator_id', $user->getKey());
        }

        return $query;
    }
}
