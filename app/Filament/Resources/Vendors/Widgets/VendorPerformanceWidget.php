<?php

namespace App\Filament\Resources\Vendors\Widgets;

use App\Models\Vendor;
use App\Services\Purchasing\VendorPerformanceService;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Database\Eloquent\Model;

/**
 * Last 12 months of delivery and price performance for the vendor being edited.
 */
class VendorPerformanceWidget extends StatsOverviewWidget
{
    public ?Model $record = null;

    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        return auth()->user()?->can('view_vendor_performance') ?? false;
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        if (! $this->record instanceof Vendor) {
            return [];
        }

        $metrics = app(VendorPerformanceService::class)->forVendor($this->record, now()->subYear(), now());

        return [
            Stat::make('Orders (12 months)', (string) $metrics['orders']),
            Stat::make('On-time delivery', $metrics['on_time_percent'].'%'),
            Stat::make('Fill rate', $metrics['fill_rate_percent'].'%'),
            Stat::make('Price change', $metrics['price_change_percent'].'%'),
            Stat::make('Rejected quantity', $metrics['rejected_qty_percent'].'%'),
        ];
    }
}
