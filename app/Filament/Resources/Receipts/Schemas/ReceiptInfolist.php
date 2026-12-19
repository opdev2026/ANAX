<?php

namespace App\Filament\Resources\Receipts\Schemas;

use App\Filament\Components\MoneyInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ReceiptInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Receipt')->columns(2)->components([
                    TextEntry::make('number')->label('Receipt #'),
                    TextEntry::make('state')->badge(),
                    TextEntry::make('purchaseOrder.number')->label('Purchase order'),
                    TextEntry::make('vendor.legal_name')->label('Vendor'),
                    TextEntry::make('warehouse.name')->label('Warehouse'),
                    TextEntry::make('vendor_packing_slip')->label('Packing slip')->placeholder('—'),
                    TextEntry::make('received_at')->dateTime()->placeholder('—'),
                    TextEntry::make('receiver.name')->label('Received by')->placeholder('—'),
                    TextEntry::make('confirmed_at')->dateTime()->placeholder('Not confirmed'),
                    TextEntry::make('has_discrepancy')->label('Discrepancy')->badge()
                        ->formatStateUsing(fn (?bool $state): string => $state ? 'Yes' : 'No'),
                    TextEntry::make('void_reason')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                ]),
                Section::make('Landed charges')
                    ->columns(2)
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_landed_cost'))
                    ->components([
                        TextEntry::make('estimated_charges_cents')->label('Estimated charges')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                        TextEntry::make('actual_charges_cents')->label('Actual charges')
                            ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state)),
                    ]),
            ]);
    }
}
