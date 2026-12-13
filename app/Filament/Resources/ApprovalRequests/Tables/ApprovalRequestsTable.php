<?php

namespace App\Filament\Resources\ApprovalRequests\Tables;

use App\Filament\Resources\ApprovalRequests\Actions\ApprovalDecisionActions;
use App\Filament\Resources\ApprovalRequests\Pages\ListApprovalRequests;
use App\Models\ApprovalRequest;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ApprovalRequestsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('rule_key')->label('Rule')->badge(),
                TextColumn::make('subject')
                    ->state(fn (ApprovalRequest $record): string => class_basename($record->approvable_type).' #'.$record->approvable_id),
                TextColumn::make('requester.name')->label('Requested by'),
                TextColumn::make('requested_value_cents')
                    ->label('Value')
                    ->formatStateUsing(fn (?int $state): ?string => $state === null ? null : '$'.number_format($state / 100, 2)),
                TextColumn::make('requested_percent')
                    ->label('Percent')
                    ->suffix('%'),
                TextColumn::make('created_at')->label('Requested')->since()->sortable(),
                TextColumn::make('status')->badge(),
            ])
            ->filters([
                Filter::make('awaiting_me')
                    ->label('Awaiting me')
                    ->query(fn (Builder $query, ListApprovalRequests $livewire): Builder => $livewire->approvalDecisionScope()->applyTo($query))
                    ->default(),
            ])
            ->recordActions([
                ViewAction::make(),
                ApprovalDecisionActions::approve(),
                ApprovalDecisionActions::reject(),
            ])
            ->defaultSort('id', 'desc');
    }
}
