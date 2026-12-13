<?php

namespace App\Filament\Pages\Settings;

use App\Models\Role;
use App\Settings\SecuritySettings;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class ManageSecuritySettings extends SettingsPage
{
    protected static string $settings = SecuritySettings::class;

    protected static ?string $navigationLabel = 'Security';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('manage_settings') ?? false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Sign-in')
                    ->columns(2)
                    ->components([
                        TextInput::make('max_failed_logins')->label('Failed attempts before lockout')->numeric()->minValue(1)->required(),
                        TextInput::make('lockout_minutes')->label('Lockout window (minutes)')->numeric()->minValue(1)->required(),
                        TextInput::make('session_timeout_minutes')->label('Idle session timeout (minutes)')->numeric()->minValue(5)->required(),
                    ]),
                Section::make('Password policy')
                    ->columns(2)
                    ->components([
                        TextInput::make('password_min_length')->label('Minimum length')->numeric()->minValue(8)->required(),
                        Toggle::make('password_requires_symbols')->label('Require a symbol'),
                    ]),
                Section::make('Multi-factor authentication')
                    ->components([
                        CheckboxList::make('mfa_roles')
                            ->label('Roles that must enrol MFA')
                            ->options(fn (): array => Role::query()->orderBy('name')->pluck('name', 'name')->all())
                            ->columns(3),
                    ]),
            ]);
    }
}
