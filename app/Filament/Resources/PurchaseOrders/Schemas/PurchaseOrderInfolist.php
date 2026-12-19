<?php

namespace App\Filament\Resources\PurchaseOrders\Schemas;

use App\Enums\PurchaseOrderState;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * The view page. Costs are shown only to users with view_cost, so the cost sections are hidden from other roles.
 */
class PurchaseOrderInfolist
{
    public static function configure(Schema $schema): Schema
    {
        $canSeeCost = fn (): bool => (bool) auth()->user()?->can('view_cost');

        return $schema
            ->columns(1)
            ->components([
                Section::make('Order')->columns(3)->components([
                    TextEntry::make('id')->label('ID'),
                    TextEntry::make('number')->label('PO #')->placeholder('Not numbered yet'),
                    TextEntry::make('state')->label('Status')->badge(),
                    TextEntry::make('type')->badge(),
                    TextEntry::make('revision')->label('Revision'),
                    TextEntry::make('vendor.legal_name')->label('Vendor'),
                    TextEntry::make('warehouse.name')->label('Warehouse'),
                    TextEntry::make('order_date')->date(),
                    TextEntry::make('expected_date')->date()->placeholder('—'),
                    TextEntry::make('approved_at')->dateTime()->placeholder('—'),
                    TextEntry::make('sent_at')->dateTime()->placeholder('—'),
                    TextEntry::make('cancel_reason')->placeholder('—')->visible(fn ($record): bool => $record->state === PurchaseOrderState::Cancelled),
                ]),
                Section::make('Lines')->components([
                    RepeatableEntry::make('lines')
                        ->hiddenLabel()
                        ->contained(false)
                        ->schema([
                            TextEntry::make('line_no')->label('#'),
                            TextEntry::make('product.sku')->label('SKU'),
                            TextEntry::make('product.name')->label('Product'),
                            TextEntry::make('uom_qty')->label('Qty (unit)'),
                            TextEntry::make('qty_base')->label('Qty (base)'),
                            TextEntry::make('qty_received_base')->label('Received (base)'),
                            TextEntry::make('qty_billed_base')->label('Billed (base)'),
                            TextEntry::make('unit_cost_cents')->label('Unit cost')->money('USD', divideBy: 100)->visible($canSeeCost),
                            TextEntry::make('line_total_cents')->label('Line total')->money('USD', divideBy: 100)->visible($canSeeCost),
                            TextEntry::make('cost_increase_percent')->label('Cost change %')->placeholder('—')->visible($canSeeCost),
                            TextEntry::make('expected_margin_percent')->label('Margin %')->placeholder('—')->visible($canSeeCost),
                            TextEntry::make('remaining_shelf_life_days')->label('Shelf life (days)')->placeholder('—'),
                        ])
                        ->columns(4),
                ]),
                Section::make('Totals')
                    ->visible($canSeeCost)
                    ->columns(3)
                    ->components([
                        TextEntry::make('subtotal_cents')->label('Subtotal')->money('USD', divideBy: 100),
                        TextEntry::make('charges_cents')->label('Expected charges')->money('USD', divideBy: 100),
                        TextEntry::make('total_cents')->label('Total')->money('USD', divideBy: 100),
                        TextEntry::make('deposit_cents')->label('Deposit')->money('USD', divideBy: 100),
                        TextEntry::make('received_value_cents')->label('Received value')->money('USD', divideBy: 100),
                        TextEntry::make('billed_value_cents')->label('Billed value')->money('USD', divideBy: 100),
                    ]),
                Section::make('Notes')->collapsed()->components([
                    TextEntry::make('notes')->placeholder('—')->columnSpanFull(),
                    TextEntry::make('internal_notes')->label('Internal notes')->placeholder('—')->columnSpanFull(),
                ]),
            ]);
    }
}
