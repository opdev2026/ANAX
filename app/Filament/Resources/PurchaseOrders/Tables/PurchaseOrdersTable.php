<?php

namespace App\Filament\Resources\PurchaseOrders\Tables;

use App\Enums\PurchaseOrderState;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Models\PurchaseOrder;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PurchaseOrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('number')->label('PO #')->searchable()->sortable()->placeholder('Draft'),
                TextColumn::make('vendor.legal_name')->label('Vendor')->searchable()->sortable(),
                TextColumn::make('warehouse.name')->label('Warehouse')->sortable(),
                TextColumn::make('type')->badge(),
                TextColumn::make('state')->label('Status')->badge()->sortable(),
                TextColumn::make('order_date')->date()->sortable(),
                TextColumn::make('expected_date')
                    ->label('Expected')
                    ->date()
                    ->sortable()
                    ->color(fn (PurchaseOrder $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (PurchaseOrder $record): ?string => $record->isOverdue() ? 'Overdue' : null),
                TextColumn::make('total_cents')
                    ->label('Total')
                    ->money('USD', divideBy: 100)
                    ->sortable()
                    ->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
            ])
            ->filters([
                SelectFilter::make('state')->options(PurchaseOrderState::class),
            ])
            ->defaultSort('id', 'desc')
            ->recordUrl(fn (PurchaseOrder $record): string => PurchaseOrderResource::getUrl('view', ['record' => $record]));
    }
}
