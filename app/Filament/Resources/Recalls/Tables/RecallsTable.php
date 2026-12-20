<?php

namespace App\Filament\Resources\Recalls\Tables;

use App\Enums\RecallState;
use App\Filament\Resources\Recalls\Actions\RecallActions;
use App\Filament\Resources\Recalls\RecallResource;
use App\Models\Recall;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class RecallsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('number')->label('Recall #')->searchable()->sortable(),
                TextColumn::make('reason')->limit(60)->searchable(),
                TextColumn::make('state')->badge(),
                TextColumn::make('lots_count')->label('Lots')->counts('lots'),
                TextColumn::make('vendor.legal_name')->label('Vendor')->placeholder('—'),
                TextColumn::make('opener.name')->label('Opened by')->placeholder('—'),
                TextColumn::make('created_at')->label('Opened')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('state')->options(RecallState::class),
            ])
            ->recordActions([
                ViewAction::make(),
                RecallActions::holdLots(),
                RecallActions::notifyCustomers(),
                RecallActions::close(),
            ])
            ->recordUrl(fn (Recall $record): string => RecallResource::getUrl('view', ['record' => $record]));
    }
}
