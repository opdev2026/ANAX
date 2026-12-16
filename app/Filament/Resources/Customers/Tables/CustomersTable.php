<?php

namespace App\Filament\Resources\Customers\Tables;

use App\Enums\CreditStatus;
use App\Enums\CustomerStatus;
use App\Enums\CustomerType;
use App\Filament\Components\MoneyInput;
use App\Filament\Resources\Customers\Actions\CustomerActions;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('account_number')->searchable()->sortable(),
                TextColumn::make('display_name')->label('Customer')->searchable()->sortable(),
                TextColumn::make('phone')->searchable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('assignedSeller.name')->label('Seller'),
                TextColumn::make('credit_status')->badge(),
                TextColumn::make('balance_cents')
                    ->label('Balance')
                    ->formatStateUsing(fn (?int $state): string => MoneyInput::format($state))
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_any_customer')),
                IconColumn::make('is_tax_exempt')->label('Tax exempt')->boolean(),
            ])
            ->filters([
                SelectFilter::make('type')->options(CustomerType::class),
                SelectFilter::make('status')->options(CustomerStatus::class),
                SelectFilter::make('credit_status')->label('Credit')->options(CreditStatus::class),
                SelectFilter::make('assigned_seller_id')
                    ->label('Seller')
                    ->relationship('assignedSeller', 'name'),
            ])
            ->recordActions([
                CustomerActions::approveAccount(),
                CustomerActions::rejectAccount(),
                CustomerActions::placeOnHold(),
                CustomerActions::releaseHold(),
                CustomerActions::requestCredit(),
                EditAction::make(),
            ])
            ->defaultSort('id', 'desc');
    }
}
