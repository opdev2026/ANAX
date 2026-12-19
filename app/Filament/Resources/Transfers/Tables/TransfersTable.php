<?php

namespace App\Filament\Resources\Transfers\Tables;

use App\Enums\TransferState;
use App\Enums\TransferType;
use App\Filament\Resources\Transfers\TransferResource;
use App\Models\Transfer;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TransfersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['fromWarehouse', 'toWarehouse']))
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Transfer #')->searchable()->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('state')->badge(),
                TextColumn::make('fromWarehouse.name')->label('From'),
                TextColumn::make('toWarehouse.name')->label('To')->placeholder('Same warehouse'),
                TextColumn::make('shipped_at')->label('Shipped')->dateTime()->placeholder('—'),
                TextColumn::make('received_at')->label('Received')->dateTime()->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('state')->options(TransferState::class),
                SelectFilter::make('type')->options(TransferType::class),
            ])
            ->recordActions([
                ViewAction::make(),
            ])
            ->recordUrl(fn (Transfer $record): string => TransferResource::getUrl('view', ['record' => $record]));
    }
}
