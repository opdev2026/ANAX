<?php

namespace App\Filament\Resources\StockAdjustments\Schemas;

use App\Filament\Components\MoneyInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StockAdjustmentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Adjustment')
                    ->schema([
                        TextEntry::make('number')->label('Adjustment #'),
                        TextEntry::make('warehouse.name')->label('Warehouse'),
                        TextEntry::make('state')->badge(),
                        TextEntry::make('reasonCode.name')->label('Default reason')->placeholder('—'),
                        TextEntry::make('requester.name')->label('Requested by')->placeholder('—'),
                        TextEntry::make('approver.name')->label('Approved by')->placeholder('—'),
                        TextEntry::make('posted_at')->dateTime()->placeholder('—'),
                        TextEntry::make('total_value_cents')
                            ->label('Value (absolute)')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                            ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                        TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                    ])
                    ->columns(2),
            ])
            ->columns(1);
    }
}
