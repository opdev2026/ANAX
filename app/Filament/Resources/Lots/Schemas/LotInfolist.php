<?php

namespace App\Filament\Resources\Lots\Schemas;

use App\Filament\Components\MoneyInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LotInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Lot')->columns(2)->components([
                    TextEntry::make('lot_number')->label('Lot number'),
                    TextEntry::make('product.sku')->label('SKU'),
                    TextEntry::make('product.name')->label('Product'),
                    TextEntry::make('stage')->badge(),
                    TextEntry::make('is_on_hold')->label('On hold')->badge()
                        ->formatStateUsing(fn (bool $state): string => $state ? 'On hold' : 'No'),
                    TextEntry::make('hold_reason')->placeholder('—'),
                    TextEntry::make('expires_on')->date()->placeholder('No expiry'),
                    TextEntry::make('days_to_expiry')->label('Days to expiry')->placeholder('—'),
                    TextEntry::make('aging_bucket')->label('Aging')->placeholder('—'),
                    TextEntry::make('received_at')->dateTime()->placeholder('—'),
                    TextEntry::make('condition_notes')->placeholder('—')->columnSpanFull(),
                ]),
                Section::make('Cost')
                    ->columns(2)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost'))
                    ->components([
                        TextEntry::make('unit_cost_cents')->label('Unit cost')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                        TextEntry::make('closeout_price_cents')->label('Closeout price')->placeholder('—')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                    ]),
            ]);
    }
}
