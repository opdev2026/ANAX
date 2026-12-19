<?php

namespace App\Filament\Resources\VendorDeposits;

use App\Filament\Resources\VendorDeposits\Pages\CreateVendorDeposit;
use App\Filament\Resources\VendorDeposits\Pages\ListVendorDeposits;
use App\Filament\Resources\VendorDeposits\Schemas\VendorDepositForm;
use App\Filament\Resources\VendorDeposits\Tables\VendorDepositsTable;
use App\Models\VendorDeposit;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class VendorDepositResource extends Resource
{
    protected static ?string $model = VendorDeposit::class;

    protected static ?string $modelLabel = 'vendor deposit';

    protected static ?string $pluralModelLabel = 'vendor deposits';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Purchasing';

    public static function form(Schema $schema): Schema
    {
        return VendorDepositForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return VendorDepositsTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVendorDeposits::route('/'),
            'create' => CreateVendorDeposit::route('/create'),
        ];
    }
}
