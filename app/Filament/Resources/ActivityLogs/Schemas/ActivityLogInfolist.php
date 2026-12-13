<?php

namespace App\Filament\Resources\ActivityLogs\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ActivityLogInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Entry')
                    ->columns(2)
                    ->components([
                        TextEntry::make('description'),
                        TextEntry::make('event')->placeholder('—'),
                        TextEntry::make('log_name')->placeholder('—'),
                        TextEntry::make('created_at')->dateTime(),
                        TextEntry::make('causer.name')->label('By')->placeholder('System'),
                        TextEntry::make('subject_type')->label('Subject')->formatStateUsing(fn (?string $state): string => class_basename((string) $state)),
                        TextEntry::make('subject_id')->label('Subject ID'),
                    ]),
                Section::make('Changes')
                    ->components([
                        TextEntry::make('attribute_changes')
                            ->hiddenLabel()
                            ->state(fn ($record): string => (string) json_encode($record->attribute_changes, JSON_PRETTY_PRINT))
                            ->fontFamily('mono')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
