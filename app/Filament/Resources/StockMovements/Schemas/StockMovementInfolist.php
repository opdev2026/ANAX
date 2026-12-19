<?php

namespace App\Filament\Resources\StockMovements\Schemas;

use App\Filament\Components\MoneyInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StockMovementInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Movement')->columns(2)->components([
                    TextEntry::make('id')->label('Movement ID'),
                    TextEntry::make('type')->badge(),
                    TextEntry::make('occurred_at')->label('Occurred')->dateTime(),
                    TextEntry::make('user.name')->label('By')->placeholder('System'),
                    TextEntry::make('product.sku')->label('SKU'),
                    TextEntry::make('lot.lot_number')->label('Lot')->placeholder('—'),
                    TextEntry::make('fromLocation.code')->label('From')->placeholder('—'),
                    TextEntry::make('toLocation.code')->label('To')->placeholder('—'),
                    TextEntry::make('from_status')->badge()->placeholder('—'),
                    TextEntry::make('to_status')->badge()->placeholder('—'),
                    TextEntry::make('qty'),
                    TextEntry::make('reverses_movement_id')->label('Reverses movement')->placeholder('—'),
                    TextEntry::make('reversedBy.id')->label('Reversed by movement')->placeholder('—'),
                    TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                ]),
                Section::make('Cost')
                    ->columns(2)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost'))
                    ->components([
                        TextEntry::make('unit_cost_cents')->label('Unit cost')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                        TextEntry::make('total_cost_cents')->label('Total cost')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                    ]),
            ]);
    }
}
