<?php

namespace App\Filament\Resources\ApprovalRules\Schemas;

use App\Models\ApprovalRule;
use App\Models\Role;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ApprovalRuleForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Rule')
                    ->columns(2)
                    ->components([
                        Placeholder::make('key_label')
                            ->label('Rule key')
                            ->content(fn (?ApprovalRule $record): string => $record?->key?->value ?? '—'),
                        TextInput::make('name')->required()->maxLength(255),
                        Toggle::make('is_active')->label('Active'),
                    ]),
                Section::make('Escalation')
                    ->columns(2)
                    ->components([
                        TextInput::make('escalate_after_minutes')
                            ->label('Escalate after (minutes)')
                            ->numeric()
                            ->minValue(1)
                            ->placeholder('Never'),
                        Select::make('escalate_to_role')
                            ->label('Escalate to role')
                            ->options(fn (): array => Role::query()->orderBy('name')->pluck('name', 'name')->all())
                            ->required(),
                    ]),
            ]);
    }
}
