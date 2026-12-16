<?php

namespace App\Filament\Resources\DistributionAgreements\Schemas;

use App\Enums\AgreementStatus;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class DistributionAgreementForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Agreement')->columns(2)->components([
                    TextInput::make('number')->disabled()->dehydrated(false)->placeholder('Assigned on save'),
                    Select::make('status')->options(AgreementStatus::class)->disabled()->dehydrated(false)
                        ->helperText('Set from the dates by the daily refresh.'),
                    Select::make('vendor_id')->label('Vendor')->relationship('vendor', 'legal_name')
                        ->searchable()->preload()->required(),
                    TextInput::make('title')->required()->maxLength(255),
                    TagsInput::make('territory')->placeholder('State codes, e.g. CA')->helperText('Use two-letter state codes or country codes.'),
                    DatePicker::make('starts_on')->required(),
                    DatePicker::make('ends_on')->label('Ends on')->afterOrEqual('starts_on'),
                    TextInput::make('alert_days_before_end')->label('Alert days before end')->numeric()->minValue(0)->default(60),
                    Toggle::make('is_exclusive')->label('Exclusive'),
                ]),
                Section::make('Brands & products')->columns(2)->components([
                    Select::make('brands')->relationship('brands', 'name')->multiple()->searchable()->preload(),
                    Select::make('products')->relationship('products', 'name')->multiple()->searchable(),
                ]),
                Section::make('Pricing & rebates')->components([
                    Textarea::make('pricing_terms')->rows(3),
                    Repeater::make('rebate_terms')->defaultItems(0)->columns(3)->schema([
                        Select::make('type')->options(['rebate' => 'Rebate', 'allowance' => 'Allowance', 'price_protection' => 'Price protection'])->required(),
                        Select::make('basis')->options(['percent_of_purchases' => '% of purchases', 'per_unit' => 'Per unit', 'fixed' => 'Fixed'])->required(),
                        TextInput::make('rate')->numeric()->required(),
                    ]),
                ]),
                Section::make('Contract')->components([
                    SpatieMediaLibraryFileUpload::make('contract')
                        ->collection('contract')
                        ->acceptedFileTypes(['application/pdf'])
                        ->maxFiles(1),
                ]),
            ]);
    }
}
