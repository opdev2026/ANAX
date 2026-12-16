<?php

namespace App\Filament\Resources\Vendors\Tables;

use App\Enums\VendorStatus;
use App\Enums\VendorType;
use App\Filament\Resources\Vendors\Actions\VendorActions;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class VendorsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('code')->searchable()->sortable(),
                TextColumn::make('legal_name')->label('Name')->searchable()->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('lead_time_days')->label('Lead time (days)')->numeric(),
            ])
            ->filters([
                SelectFilter::make('type')->options(VendorType::class),
                SelectFilter::make('status')->options(VendorStatus::class),
            ])
            ->recordActions([
                VendorActions::placeOnHold(),
                VendorActions::releaseHold(),
                EditAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
