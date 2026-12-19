<?php

namespace App\Filament\Pages\Settings;

use App\Enums\CostingMethod;
use App\Settings\InventorySettings;
use Filament\Forms\Components\Select;
use Filament\Pages\SettingsPage;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/**
 * Costing method for issued stock. Locked once any stock has been received: the method then cannot change.
 */
class ManageInventorySettings extends SettingsPage
{
    protected static string $settings = InventorySettings::class;

    protected static ?string $navigationLabel = 'Inventory';

    protected static string|\UnitEnum|null $navigationGroup = 'Administration';

    public static function canAccess(): bool
    {
        return Auth::user()?->can('manage_settings') ?? false;
    }

    public function form(Schema $schema): Schema
    {
        $locked = app(InventorySettings::class)->costing_locked;

        return $schema
            ->columns(1)
            ->components([
                Section::make('Costing')
                    ->description($locked
                        ? 'Stock has been received, so the costing method is locked.'
                        : 'The costing method is locked as soon as stock is first received.')
                    ->columns(1)
                    ->components([
                        Select::make('costing_method')
                            ->label('Costing method')
                            ->options(CostingMethod::class)
                            ->required()
                            ->disabled($locked)
                            ->dehydrated(! $locked),
                    ]),
            ]);
    }
}
