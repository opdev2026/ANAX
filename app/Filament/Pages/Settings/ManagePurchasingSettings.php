<?php

namespace App\Filament\Pages\Settings;

use App\Settings\PurchasingSettings;
use Filament\Forms\Components\TextInput;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/**
 * Thresholds for cost-change alerts, the reorder review period and the sales window used for reorder targets.
 */
class ManagePurchasingSettings extends SettingsPage
{
    protected static string $settings = PurchasingSettings::class;

    protected static ?string $navigationLabel = 'Purchasing';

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
                Section::make('Cost changes')->columns(1)->components([
                    TextInput::make('cost_increase_alert_percent')
                        ->label('Alert when a cost rises by more than (%)')
                        ->numeric()
                        ->minValue(0)
                        ->required(),
                ]),
                Section::make('Reorder')->columns(2)->components([
                    TextInput::make('review_days')
                        ->label('Review period (days)')
                        ->helperText('Stock needed until the next review, added to the lead time.')
                        ->integer()
                        ->minValue(0)
                        ->required(),
                    TextInput::make('sales_velocity_days')
                        ->label('Sales window (days)')
                        ->helperText('Days of sales used to estimate daily demand.')
                        ->integer()
                        ->minValue(1)
                        ->required(),
                ]),
            ]);
    }
}
