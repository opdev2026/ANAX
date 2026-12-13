<?php

namespace App\Filament\Resources\ReasonCodes\Schemas;

use App\Enums\ReasonCodeType;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class ReasonCodeForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Reason code')
                    ->columns(2)
                    ->components([
                        Select::make('type')->options(ReasonCodeType::class)->required(),
                        TextInput::make('code')
                            ->required()
                            ->alphaDash()
                            ->maxLength(50)
                            ->unique(
                                table: 'reason_codes',
                                column: 'code',
                                ignoreRecord: true,
                                modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule->where('type', $get('type')),
                            ),
                        TextInput::make('name')->required()->maxLength(255),
                        Toggle::make('requires_photo')->label('Requires photo'),
                        Toggle::make('is_active')->label('Active'),
                    ]),
            ]);
    }
}
