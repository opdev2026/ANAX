<?php

namespace App\Filament\Resources\Roles\Schemas;

use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RoleInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Role')
                    ->columns(2)
                    ->components([
                        TextEntry::make('name')->label('Key'),
                        TextEntry::make('description')->placeholder('—'),
                        IconEntry::make('alert_on_new_device')->label('Alert on new-device sign-in')->boolean(),
                        IconEntry::make('is_system')->label('System role')->boolean(),
                    ]),
                Section::make('Permissions')
                    ->components([
                        TextEntry::make('permissions.name')->label('Granted')->badge()->placeholder('None'),
                    ]),
            ]);
    }
}
