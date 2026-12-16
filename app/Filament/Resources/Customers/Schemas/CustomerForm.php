<?php

namespace App\Filament\Resources\Customers\Schemas;

use App\Enums\AddressType;
use App\Enums\CertificateStatus;
use App\Enums\CertificateType;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Filament\Components\MoneyInput;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Credit limit and payment terms are disabled and not saved unless the user holds edit_customer_credit. The
 * assigned seller can be changed only with scope_all_customers.
 */
class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        $canEditCredit = static fn (): bool => (bool) auth()->user()?->can('edit_customer_credit');
        $canReassign = static fn (): bool => (bool) auth()->user()?->can('scope_all_customers');

        return $schema
            ->columns(1)
            ->components([
                Section::make('Account')->columns(2)->components([
                    TextInput::make('account_number')->disabled()->dehydrated(false)->placeholder('Assigned on save'),
                    Select::make('status')->options(CustomerStatus::class)->disabled()->dehydrated(false),
                    Select::make('type')->options(CustomerType::class)->required()->disabledOn('edit'),
                    TextInput::make('business_name')->maxLength(255),
                    TextInput::make('first_name')->maxLength(255),
                    TextInput::make('last_name')->maxLength(255),
                    TextInput::make('phone')->tel()->maxLength(64),
                    TextInput::make('email')->email()->maxLength(255),
                    Select::make('source')->options(['phone' => 'Phone', 'counter' => 'Counter', 'online' => 'Online', 'migration' => 'Migration'])->default('counter'),
                    Select::make('assigned_seller_id')->label('Assigned seller')
                        ->relationship('assignedSeller', 'name')
                        ->searchable()
                        ->disabled(fn (): bool => ! $canReassign())
                        ->dehydrated(fn (): bool => $canReassign()),
                ]),
                Section::make('Addresses')->components([
                    Repeater::make('addresses')
                        ->relationship()
                        ->defaultItems(0)
                        ->columns(3)
                        ->schema([
                            Select::make('type')->options(AddressType::class)->required(),
                            TextInput::make('label')->maxLength(255),
                            Toggle::make('is_default')->label('Default'),
                            TextInput::make('line1')->label('Address')->required()->maxLength(255)->columnSpan(2),
                            TextInput::make('line2')->label('Address line 2')->maxLength(255),
                            TextInput::make('city')->required()->maxLength(255),
                            TextInput::make('state')->required()->length(2),
                            TextInput::make('zip')->required()->maxLength(16),
                            TextInput::make('country')->default('US')->length(2),
                        ]),
                ]),
                Section::make('Contacts')->components([
                    Repeater::make('contacts')
                        ->relationship()
                        ->defaultItems(0)
                        ->columns(3)
                        ->schema([
                            TextInput::make('name')->required()->maxLength(255),
                            TextInput::make('title')->maxLength(255),
                            TextInput::make('email')->email()->maxLength(255),
                            TextInput::make('phone')->tel()->maxLength(64),
                            Toggle::make('receives_invoices')->label('Receives invoices'),
                            Toggle::make('receives_statements')->label('Receives statements'),
                        ]),
                ]),
                Section::make('Terms & pricing')->columns(2)->components([
                    Select::make('price_list_id')->label('Price list')
                        ->relationship('priceList', 'name')
                        ->searchable(),
                    Select::make('payment_term_id')->label('Payment terms')
                        ->relationship('paymentTerm', 'name')
                        ->disabled(fn (): bool => ! $canEditCredit())
                        ->dehydrated(fn (): bool => $canEditCredit())
                        ->helperText('Changed by the owner through a credit request.'),
                    MoneyInput::make('credit_limit_cents')->label('Credit limit')
                        ->disabled(fn (): bool => ! $canEditCredit())
                        ->dehydrated(fn (): bool => $canEditCredit()),
                    TextInput::make('min_shelf_life_days')->label('Minimum shelf life (days)')->numeric()->minValue(0),
                    Textarea::make('hold_reason')->disabled()->dehydrated(false)->columnSpanFull(),
                ]),
                Section::make('Documents')->components([
                    Repeater::make('certificates')
                        ->relationship()
                        ->defaultItems(0)
                        ->columns(3)
                        ->schema([
                            Select::make('type')->options(CertificateType::class)->required(),
                            TextInput::make('number')->maxLength(255),
                            TextInput::make('state')->length(2),
                            DatePicker::make('issued_on'),
                            DatePicker::make('expires_on'),
                            Select::make('status')->options(CertificateStatus::class)->default('pending'),
                        ]),
                    SpatieMediaLibraryFileUpload::make('documents')
                        ->collection('documents')
                        ->multiple()
                        ->label('Permit and ID files'),
                ]),
            ]);
    }
}
