<?php

namespace App\Filament\Resources\ApprovalRequests\Schemas;

use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ApprovalRequestInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Request')
                    ->columns(2)
                    ->components([
                        TextEntry::make('rule_key')->label('Rule')->badge(),
                        TextEntry::make('status')->badge(),
                        TextEntry::make('requester.name')->label('Requested by'),
                        TextEntry::make('created_at')->label('Requested at')->dateTime(),
                        TextEntry::make('requested_value_cents')
                            ->label('Value')
                            ->formatStateUsing(fn (?int $state): ?string => $state === null ? null : '$'.number_format($state / 100, 2))
                            ->placeholder('—'),
                        TextEntry::make('requested_percent')->label('Percent')->suffix('%')->placeholder('—'),
                        TextEntry::make('decider.name')->label('Decided by')->placeholder('—'),
                        TextEntry::make('decision_reason')->label('Decision reason')->placeholder('—'),
                    ]),
                Section::make('Subject')
                    ->components([
                        TextEntry::make('approvable_type')->label('Type')->formatStateUsing(fn (string $state): string => class_basename($state)),
                        TextEntry::make('approvable_id')->label('ID'),
                    ]),
                Section::make('Context snapshot')
                    ->components([
                        TextEntry::make('context')
                            ->hiddenLabel()
                            ->state(fn ($record): string => (string) json_encode($record->context, JSON_PRETTY_PRINT))
                            ->fontFamily('mono')
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
