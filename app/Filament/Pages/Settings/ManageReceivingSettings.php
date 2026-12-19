<?php

namespace App\Filament\Pages\Settings;

use App\Settings\ReceivingSettings;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/**
 * Over-receipt tolerance and the shelf-life fallback used when checking goods at receipt.
 */
class ManageReceivingSettings extends SettingsPage
{
    protected static string $settings = ReceivingSettings::class;

    protected static ?string $navigationLabel = 'Receiving';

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
                Section::make('Quantities')->columns(1)->components([
                    TextInput::make('over_receipt_tolerance_percent')
                        ->label('Over-receipt tolerance (%)')
                        ->helperText('Receiving more than the ordered quantity by up to this percent needs no approval.')
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ]),
                Section::make('Shelf life')->columns(1)->components([
                    TextInput::make('default_min_shelf_life_days')
                        ->label('Default minimum shelf life (days)')
                        ->helperText('Used for products that set no minimum. Leave empty for no check.')
                        ->integer()
                        ->minValue(0),
                ]),
            ]);
    }
}
