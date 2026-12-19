<?php

namespace App\Http\Controllers;

use App\Models\StockCount;
use App\Models\StockCountLine;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The printable blind count sheet: bin, product, lot and pallet with an empty box to write the counted quantity. The
 * expected quantity is never selected, so it cannot reach the printed page.
 */
class StockCountSheetController extends Controller
{
    public function __invoke(StockCount $stockCount): Response
    {
        Gate::authorize('record_stock_count');

        $lines = StockCountLine::query()
            ->select(['id', 'stock_count_id', 'product_id', 'lot_id', 'location_id', 'pallet_id', 'status'])
            ->with(['product:id,sku,name', 'lot:id,lot_number', 'location:id,code', 'pallet:id,code'])
            ->where('stock_count_id', $stockCount->getKey())
            ->get()
            ->sortBy(fn (StockCountLine $line): string => ($line->location?->code ?? '').'|'.($line->product?->sku ?? ''))
            ->values();

        return response()
            ->view('stock-counts.sheet', ['stockCount' => $stockCount, 'lines' => $lines])
            ->header('Content-Type', 'text/html; charset=UTF-8');
    }
}
