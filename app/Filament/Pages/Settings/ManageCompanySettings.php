<?php

namespace App\Filament\Pages\Settings;

use App\Settings\CompanySettings;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class ManageCompanySettings extends SettingsPage
{
    protected static string $settings = CompanySettings::class;

    protected static ?string $navigationLabel = 'Company';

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
                Section::make('Legal entity')
                    ->columns(2)
                    ->components([
                        TextInput::make('legal_name')->label('Legal name'),
                        TextInput::make('ein')->label('EIN'),
                        TextInput::make('address')->label('Address'),
                        TextInput::make('phone')->label('Phone'),
                        TextInput::make('timezone')->label('Time zone')->placeholder('America/Los_Angeles'),
                    ]),
            ]);
    }
}
