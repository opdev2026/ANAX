<?php

namespace App\Filament\Resources\Receipts;

use App\Filament\Resources\Receipts\Pages\ListReceipts;
use App\Filament\Resources\Receipts\Pages\ViewReceipt;
use App\Filament\Resources\Receipts\RelationManagers\LandedCostRelationManager;
use App\Filament\Resources\Receipts\RelationManagers\LinesRelationManager;
use App\Filament\Resources\Receipts\RelationManagers\PutawayTasksRelationManager;
use App\Filament\Resources\Receipts\Schemas\ReceiptInfolist;
use App\Filament\Resources\Receipts\Tables\ReceiptsTable;
use App\Models\Receipt;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;

/**
 * Receipts are raised from the warehouse receiving page, never created here. Here they are listed, viewed, confirmed
 * (drafts) and voided (confirmed receipts that nothing has moved on from).
 */
class ReceiptResource extends Resource
{
    protected static ?string $model = Receipt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxArrowDown;

    protected static string|\UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $recordTitleAttribute = 'number';

    protected static ?string $modelLabel = 'receipt';

    protected static ?string $pluralModelLabel = 'receipts';

    public static function infolist(Schema $schema): Schema
    {
        return ReceiptInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ReceiptsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [
            LinesRelationManager::class,
            LandedCostRelationManager::class,
            PutawayTasksRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListReceipts::route('/'),
            'view' => ViewReceipt::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
