<?php

namespace App\Filament\Resources\Pallets;

use App\Filament\Resources\Pallets\Pages\ListPallets;
use App\Filament\Resources\Pallets\Pages\ViewPallet;
use App\Filament\Resources\Pallets\RelationManagers\BalancesRelationManager;
use App\Filament\Resources\Pallets\Tables\PalletsTable;
use App\Models\Pallet;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

class PalletResource extends Resource
{
    protected static ?string $model = Pallet::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $recordTitleAttribute = 'code';

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Pallet')->columns(2)->components([
                    TextEntry::make('code'),
                    TextEntry::make('status')->badge(),
                    TextEntry::make('warehouse.code')->label('Warehouse'),
                    TextEntry::make('location.code')->label('Location')->placeholder('Not placed'),
                    TextEntry::make('is_mixed')->label('Mixed')->formatStateUsing(fn (bool $state): string => $state ? 'Yes' : 'No'),
                ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return PalletsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            BalancesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPallets::route('/'),
            'view' => ViewPallet::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
