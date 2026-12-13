<?php

namespace App\Filament\Resources\Users\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class UserInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Profile')
                    ->columns(2)
                    ->components([
                        TextEntry::make('name'),
                        TextEntry::make('email'),
                        TextEntry::make('phone')->placeholder('—'),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('roles.name')->label('Roles')->badge(),
                        TextEntry::make('last_login_at')->label('Last login')->dateTime()->placeholder('Never'),
                        TextEntry::make('last_login_ip')->label('Last login IP')->placeholder('—'),
                        TextEntry::make('deactivated_at')->label('Deactivated')->dateTime()->placeholder('—'),
                    ]),
                Section::make('Login restrictions')
                    ->columns(2)
                    ->components([
                        TextEntry::make('login_hours_start')->label('Allowed from')->placeholder('Any time'),
                        TextEntry::make('login_hours_end')->label('Allowed until')->placeholder('Any time'),
                        TextEntry::make('allowed_ip_ranges')->label('Allowed IP ranges')->listWithLineBreaks()->placeholder('Any address'),
                    ]),
            ]);
    }
}
