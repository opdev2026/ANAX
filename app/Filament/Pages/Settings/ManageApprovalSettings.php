<?php

namespace App\Filament\Pages\Settings;

use App\Settings\ApprovalSettings;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class ManageApprovalSettings extends SettingsPage
{
    protected static string $settings = ApprovalSettings::class;

    protected static ?string $navigationLabel = 'Approvals';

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
                Section::make('Timing')
                    ->columns(2)
                    ->components([
                        TextInput::make('default_escalation_minutes')->label('Default escalation (minutes)')->numeric()->minValue(1)->required(),
                        TextInput::make('approval_reminder_minutes')->label('Reminder interval (minutes)')->numeric()->minValue(1)->required(),
                    ]),
            ]);
    }
}
