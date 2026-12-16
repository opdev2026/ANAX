<?php

namespace App\Filament\Resources\Vendors\Schemas;

use App\Enums\VendorStatus;
use App\Enums\VendorType;
use App\Filament\Components\MoneyInput;
use App\Models\Vendor;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Tax ID, terms, minimum order and contacts are private: the sections are hidden and not saved for anyone
 * without view_vendor_private (Inventory sees the vendor name only).
 */
class VendorForm
{
    public static function configure(Schema $schema): Schema
    {
        $canSeePrivate = static fn (): bool => (bool) auth()->user()?->can('view_vendor_private');

        return $schema
            ->columns(1)
            ->components([
                Section::make('General')->columns(2)->components([
                    TextInput::make('code')->disabled()->dehydrated(false)->placeholder('Assigned on save'),
                    TextInput::make('legal_name')->required()->maxLength(255),
                    TextInput::make('dba_name')->label('DBA')->maxLength(255),
                    Select::make('type')->options(VendorType::class)->required(),
                    Select::make('status')->options(VendorStatus::class)->disabled()->dehydrated(false)
                        ->helperText('Change with the Place on hold and Release hold actions.'),
                    TextInput::make('lead_time_days')->numeric()->minValue(0)->default(0),
                    TextInput::make('email')->email()->maxLength(255),
                    TextInput::make('phone')->maxLength(64),
                    TextInput::make('website')->url()->maxLength(255),
                    Textarea::make('notes')->columnSpanFull(),
                ]),
                Section::make('Tax & terms')
                    ->visible($canSeePrivate)
                    ->columns(2)
                    ->components([
                        TextInput::make('tax_id')->label('Tax ID (EIN)')->password()->revealable()->maxLength(64)
                            ->dehydrated(fn (): bool => $canSeePrivate()),
                        Toggle::make('is_1099_eligible')->label('1099 eligible')->dehydrated(fn (): bool => $canSeePrivate()),
                        Select::make('payment_term_id')->label('Payment terms')
                            ->relationship('paymentTerm', 'name')
                            ->dehydrated(fn (): bool => $canSeePrivate()),
                        MoneyInput::make('minimum_order_cents')->label('Minimum order')
                            ->dehydrated(fn (): bool => $canSeePrivate()),
                    ]),
                Section::make('Contacts')
                    ->visible($canSeePrivate)
                    ->components([
                        Repeater::make('contacts')
                            ->relationship()
                            ->defaultItems(0)
                            ->dehydrated(fn (): bool => $canSeePrivate())
                            ->columns(3)
                            ->schema([
                                TextInput::make('name')->required()->maxLength(255),
                                TextInput::make('title')->maxLength(255),
                                TextInput::make('email')->email()->maxLength(255),
                                TextInput::make('phone')->maxLength(64),
                                Toggle::make('is_primary')->label('Primary'),
                                Toggle::make('receives_po')->label('Receives POs'),
                            ]),
                    ]),
            ]);
    }
}
