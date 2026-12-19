<?php

namespace App\Filament\Resources\ReorderSuggestions\Tables;

use App\Models\ReorderSuggestion;
use App\Services\Purchasing\ReorderService;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Notifications\Notification;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;

class ReorderSuggestionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->label('ID')->sortable(),
                TextColumn::make('product.sku')->label('SKU')->searchable(),
                TextColumn::make('product.name')->label('Product')->searchable()->wrap(),
                TextColumn::make('warehouse.name')->label('Warehouse'),
                TextColumn::make('vendor.legal_name')->label('Preferred vendor')->placeholder('None')->visible(fn (): bool => (bool) auth()->user()?->can('view_cost')),
                TextColumn::make('qty_available')->label('On hand')->numeric(decimalPlaces: 2),
                TextColumn::make('qty_on_order')->label('On order')->numeric(decimalPlaces: 2),
                TextColumn::make('reorder_point')->label('Reorder point')->numeric(decimalPlaces: 2),
                TextColumn::make('avg_daily_sales')->label('Avg daily sales')->numeric(decimalPlaces: 2),
                TextColumn::make('suggested_qty_base')->label('Suggested (base)')->numeric(decimalPlaces: 2),
                TextInputColumn::make('suggested_uom_qty')
                    ->label('Order qty (unit)')
                    ->rules(['required', 'numeric', 'min:0.0001'])
                    ->disabled(fn (ReorderSuggestion $record): bool => $record->status->value !== 'open' || ! (auth()->user()?->can('convert_reorder_suggestions') ?? false))
                    ->updateStateUsing(fn (mixed $state, ReorderSuggestion $record, ReorderService $reorders): float => $reorders
                        ->updateSuggestedQuantity(auth()->user(), $record, (float) $state)
                        ->suggested_uom_qty),
                TextColumn::make('status')->badge(),
                TextColumn::make('generated_on')->date(),
            ])
            ->defaultSort('id', 'desc')
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('createPurchaseOrders')
                        ->label('Create purchase orders')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => auth()->user()?->can('convert_reorder_suggestions') ?? false)
                        ->action(function (Collection $records, ReorderService $reorders): void {
                            $result = $reorders->createPurchaseOrders(auth()->user(), $records);

                            Notification::make()
                                ->title(count($result['orders']).' purchase order(s) created, '.count($result['skipped']).' skipped')
                                ->success()
                                ->send();
                        }),
                    BulkAction::make('dismiss')
                        ->label('Dismiss')
                        ->requiresConfirmation()
                        ->visible(fn (): bool => auth()->user()?->can('convert_reorder_suggestions') ?? false)
                        ->action(function (Collection $records, ReorderService $reorders): void {
                            $reorders->dismiss(auth()->user(), $records);

                            Notification::make()->title('Suggestions dismissed')->success()->send();
                        }),
                ]),
            ]);
    }
}
