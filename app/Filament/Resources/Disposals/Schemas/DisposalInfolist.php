<?php

namespace App\Filament\Resources\Disposals\Schemas;

use App\Filament\Components\MoneyInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DisposalInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Disposal')
                    ->schema([
                        TextEntry::make('number')->label('Disposal #'),
                        TextEntry::make('type')->badge(),
                        TextEntry::make('state')->badge(),
                        TextEntry::make('warehouse.name')->label('Warehouse'),
                        TextEntry::make('reasonCode.name')->label('Reason')->placeholder('—'),
                        TextEntry::make('recipient_name')->label('Recipient')->placeholder('—'),
                        TextEntry::make('requester.name')->label('Requested by')->placeholder('—'),
                        TextEntry::make('posted_at')->dateTime()->placeholder('—'),
                        TextEntry::make('total_value_cents')
                            ->label('Value')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                            ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                        TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                    ])
                    ->columns(2),
            ])
            ->columns(1);
    }
}
