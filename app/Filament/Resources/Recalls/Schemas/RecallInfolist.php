<?php

namespace App\Filament\Resources\Recalls\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class RecallInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Recall')
                ->schema([
                    TextEntry::make('number'),
                    TextEntry::make('state')->badge(),
                    TextEntry::make('reason'),
                    TextEntry::make('vendor.legal_name')->label('Vendor')->placeholder('—'),
                    TextEntry::make('opener.name')->label('Opened by')->placeholder('—'),
                    TextEntry::make('closed_at')->dateTime()->placeholder('—'),
                ])
                ->columns(2),
        ])->columns(1);
    }
}
