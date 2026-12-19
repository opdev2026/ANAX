<?php

namespace App\Filament\Resources\Disposals\Tables;

use App\Enums\DisposalState;
use App\Enums\DisposalType;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\Disposals\Actions\DisposalActions;
use App\Filament\Resources\Disposals\DisposalResource;
use App\Models\Disposal;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class DisposalsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with([
                'warehouse',
                'requester',
                'approvalRequests' => fn ($requests) => $requests->pending(),
            ]))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Disposal #')->searchable()->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('state')->badge(),
                TextColumn::make('warehouse.name')->label('Warehouse'),
                TextColumn::make('recipient_name')->label('Recipient')->placeholder('—'),
                TextColumn::make('requester.name')->label('Requested by')->placeholder('—'),
                TextColumn::make('total_value_cents')
                    ->label('Value')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                TextColumn::make('posted_at')->label('Posted')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('state')->options(DisposalState::class),
                SelectFilter::make('type')->options(DisposalType::class),
            ])
            ->recordActions([
                ViewAction::make(),
                DisposalActions::submit(),
                DisposalActions::approve(),
                DisposalActions::reject(),
            ])
            ->recordUrl(fn (Disposal $record): string => DisposalResource::getUrl('view', ['record' => $record]));
    }
}
