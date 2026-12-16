<?php

namespace App\Filament\Resources\Customers;

use App\Filament\Resources\Customers\Pages\CreateCustomer;
use App\Filament\Resources\Customers\Pages\EditCustomer;
use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Filament\Resources\Customers\RelationManagers\CreditRequestsRelationManager;
use App\Filament\Resources\Customers\RelationManagers\NotesRelationManager;
use App\Filament\Resources\Customers\Schemas\CustomerForm;
use App\Filament\Resources\Customers\Tables\CustomersTable;
use App\Models\Customer;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sellers see only their own customers. The same scope applies to the list, the edit page (a customer outside it
 * is not found), global search and the relation managers.
 */
class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static string|\UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $recordTitleAttribute = 'display_name';

    /** @var list<string> */
    protected static array $globallySearchableAttributes = ['display_name', 'account_number', 'phone', 'email'];

    public static function form(Schema $schema): Schema
    {
        return CustomerForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return CustomersTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            NotesRelationManager::class,
            CreditRequestsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return static::scopedQuery(parent::getEloquentQuery());
    }

    public static function getGlobalSearchEloquentQuery(): Builder
    {
        return static::scopedQuery(parent::getGlobalSearchEloquentQuery());
    }

    /**
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public static function scopedQuery(Builder $query): Builder
    {
        $user = auth()->user();

        return $query
            ->visibleTo($user)
            ->with(['paymentTerm:id,name', 'assignedSeller:id,name', 'priceList:id,name', 'pendingWholesaleApproval']);
    }
}
