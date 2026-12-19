<?php

namespace App\Filament\Resources\Receipts\RelationManagers;

use App\Filament\Components\MoneyInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Landed cost allocations of a receipt: estimates, then the actual bill that replaced them. Only for view_landed_cost.
 */
class LandedCostRelationManager extends RelationManager
{
    protected static string $relationship = 'landedCostAllocations';

    protected static ?string $title = 'Landed cost';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()?->can('view_landed_cost') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['charge', 'receiptLine.product']))
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('basis')->badge(),
                TextColumn::make('receiptLine.product.sku')->label('SKU')->placeholder('All lines'),
                TextColumn::make('amount_cents')->label('Amount')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                TextColumn::make('cogs_adjustment_cents')->label('To COGS')->placeholder('—')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : MoneyInput::format($state)),
                TextColumn::make('inventory_adjustment_cents')->label('To inventory')->placeholder('—')
                    ->formatStateUsing(fn (?int $state): string => $state === null ? '—' : MoneyInput::format($state)),
                TextColumn::make('is_superseded')->label('Superseded')->formatStateUsing(fn (?bool $state): string => $state ? 'Yes' : 'No'),
            ])
            ->recordActions([])
            ->toolbarActions([]);
    }
}
