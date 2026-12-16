<?php

namespace App\Filament\Resources\PaymentTerms\Schemas;

use App\Enums\PaymentTermType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class PaymentTermForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Payment term')->columns(2)->components([
                    TextInput::make('code')->required()->unique(ignoreRecord: true)->maxLength(32),
                    TextInput::make('name')->required()->maxLength(255),
                    Select::make('type')->options(PaymentTermType::class)->required(),
                    TextInput::make('net_days')->numeric()->minValue(0)->default(0),
                    TextInput::make('discount_percent')->numeric()->minValue(0)->maxValue(100)->suffix('%'),
                    TextInput::make('discount_days')->numeric()->minValue(0),
                    Toggle::make('is_active')->label('Active')->default(true),
                ]),
            ]);
    }
}
