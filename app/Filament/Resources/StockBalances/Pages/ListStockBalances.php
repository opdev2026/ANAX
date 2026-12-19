<?php

namespace App\Filament\Resources\StockBalances\Pages;

use App\Enums\StockStatus;
use App\Filament\Resources\StockBalances\StockBalanceResource;
use App\Models\StockBalance;
use App\Services\Inventory\StockExportService;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ListStockBalances extends ListRecords
{
    protected static string $resource = StockBalanceResource::class;

    public function table(Table $table): Table
    {
        return parent::table($table)
            ->filters([
                SelectFilter::make('status')->options(StockStatus::class),
            ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('exportCsv')
                ->label('Export CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->visible(fn (): bool => (bool) auth()->user()?->can('export_stock_on_hand'))
                ->action(function (StockExportService $exporter) {
                    $user = auth()->user();
                    $balances = StockBalanceResource::visibleQuery(StockBalance::query(), $user)->orderByDesc('id')->get();

                    return $exporter->csv($user, 'stock-on-hand.csv', $exporter->stockOnHandColumns(), $balances);
                }),
        ];
    }
}
