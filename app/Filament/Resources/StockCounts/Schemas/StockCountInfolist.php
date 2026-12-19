<?php

namespace App\Filament\Resources\StockCounts\Schemas;

use App\Filament\Components\MoneyInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StockCountInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Count')
                    ->schema([
                        TextEntry::make('number')->label('Count #'),
                        TextEntry::make('warehouse.name')->label('Warehouse'),
                        TextEntry::make('type')->badge(),
                        TextEntry::make('state')->badge(),
                        TextEntry::make('is_blind')->label('Blind')->formatStateUsing(fn (?bool $state): string => $state ? 'Yes' : 'No'),
                        TextEntry::make('freeze_movements')->label('Freezes bins')->formatStateUsing(fn (?bool $state): string => $state ? 'Yes' : 'No'),
                        TextEntry::make('scheduled_for')->date(),
                        TextEntry::make('started_at')->dateTime()->placeholder('—'),
                        TextEntry::make('posted_at')->dateTime()->placeholder('—'),
                        TextEntry::make('total_variance_value_cents')
                            ->label('Variance value')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                            ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                    ])
                    ->columns(2),
            ])
            ->columns(1);
    }
}
