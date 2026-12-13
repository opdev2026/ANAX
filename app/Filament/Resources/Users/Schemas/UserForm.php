<?php

namespace App\Filament\Resources\Users\Schemas;

use App\Enums\UserStatus;
use App\Filament\Components\ApprovalLimitsRepeater;
use App\Models\Role;
use App\Models\User;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class UserForm
{
    public static function configure(Schema $schema): Schema
    {
        $cashierRoleId = (string) Role::query()->where('name', 'cashier')->value('id');

        return $schema
            ->columns(1)
            ->components([
                Section::make('Profile')
                    ->columns(2)
                    ->components([
                        TextInput::make('name')->required()->maxLength(255),
                        TextInput::make('email')->email()->required()->unique(ignoreRecord: true)->maxLength(255),
                        TextInput::make('phone')->tel()->maxLength(32),
                        Placeholder::make('status_label')
                            ->label('Status')
                            ->content(fn (?User $record): string => $record?->status?->getLabel() ?? UserStatus::Invited->getLabel()),
                    ]),
                Section::make('Access')
                    ->columns(2)
                    ->components([
                        Select::make('roles')
                            ->relationship('roles', 'name')
                            ->multiple()
                            ->preload()
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('pos_pin')
                            ->label('Register PIN')
                            ->password()
                            ->revealable(false)
                            ->numeric()
                            ->minLength(4)
                            ->maxLength(6)
                            ->helperText(fn (?User $record): string => filled($record?->pos_pin)
                                ? '4–6 digits. Leave blank to keep the current PIN.'
                                : '4–6 digits. Required for cashiers.')
                            ->visibleJs("(\$get('roles') ?? []).map(String).includes('{$cashierRoleId}')")
                            ->required(fn (Get $get, ?User $record): bool => in_array($cashierRoleId, array_map('strval', $get('roles') ?? []), true) && blank($record?->pos_pin))
                            ->dehydrated(fn (Get $get, ?string $state): bool => in_array($cashierRoleId, array_map('strval', $get('roles') ?? []), true) && filled($state)),
                    ]),
                Section::make('Login restrictions')
                    ->columns(2)
                    ->components([
                        Toggle::make('restrict_login_hours')
                            ->label('Restrict login hours')
                            ->dehydrated(true)
                            ->afterStateUpdatedJs(<<<'JS'
                                if (! $state) { $set('login_hours_start', null); $set('login_hours_end', null) }
                                JS)
                            ->afterStateHydrated(fn (Toggle $component, ?User $record): mixed => $component->state(filled($record?->login_hours_start))),
                        TimePicker::make('login_hours_start')
                            ->label('Allowed from')
                            ->seconds(false)
                            ->visibleJs("\$get('restrict_login_hours')")
                            ->dehydrated(fn (Get $get): bool => (bool) $get('restrict_login_hours')),
                        TimePicker::make('login_hours_end')
                            ->label('Allowed until')
                            ->seconds(false)
                            ->visibleJs("\$get('restrict_login_hours')")
                            ->dehydrated(fn (Get $get): bool => (bool) $get('restrict_login_hours')),
                        TagsInput::make('allowed_ip_ranges')
                            ->label('Allowed IP ranges (CIDR)')
                            ->placeholder('10.0.0.0/8')
                            ->columnSpanFull(),
                    ]),
                Section::make('Approval limits')
                    ->components([
                        ApprovalLimitsRepeater::make('Overrides role limits'),
                    ]),
            ]);
    }
}
