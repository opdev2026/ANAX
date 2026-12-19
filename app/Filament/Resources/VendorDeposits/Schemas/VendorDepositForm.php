<?php

namespace App\Filament\Resources\VendorDeposits\Schemas;

use App\Filament\Components\MoneyInput;
use App\Models\PurchaseOrder;
use App\Models\Vendor;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class VendorDepositForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Deposit')->columns(2)->components([
                    Select::make('vendor_id')
                        ->label('Vendor')
                        ->options(fn (): array => Vendor::query()->active()->orderBy('legal_name')->pluck('legal_name', 'id')->all())
                        ->searchable()
                        ->helperText('Required when no purchase order is chosen.')
                        ->required(fn (Get $get): bool => blank($get('purchase_order_id'))),
                    Select::make('purchase_order_id')
                        ->label('Purchase order')
                        ->options(fn (): array => PurchaseOrder::query()->open()->orderByDesc('id')->limit(100)->get()
                            ->mapWithKeys(fn (PurchaseOrder $order): array => [$order->getKey() => ($order->number ?? "Draft #{$order->getKey()}")])
                            ->all())
                        ->searchable(),
                    MoneyInput::make('amount_cents')->label('Amount')->required(),
                    Select::make('method')
                        ->options(['check' => 'Check', 'ach' => 'ACH', 'card' => 'Card', 'wire' => 'Wire'])
                        ->required(),
                    DatePicker::make('paid_on')->default(now()->toDateString())->required(),
                    TextInput::make('reference')->maxLength(255),
                ]),
            ]);
    }
}
