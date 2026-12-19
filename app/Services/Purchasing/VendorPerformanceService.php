<?php

namespace App\Services\Purchasing;

use App\Enums\PurchaseOrderState;
use App\Models\Vendor;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Vendor performance over a period (spec 05 §6). Every figure is an aggregate query; nothing is summed in PHP.
 *
 * Rejected quantity is the cancelled or short-closed quantity until Phase 06 records rejections at receiving.
 */
class VendorPerformanceService
{
    /**
     * @return array{orders: int, on_time_percent: ?float, fill_rate_percent: ?float, price_change_percent: ?float, rejected_qty_percent: ?float}
     */
    public function forVendor(Vendor $vendor, CarbonInterface $from, CarbonInterface $to): array
    {
        $excluded = [PurchaseOrderState::Draft->value, PurchaseOrderState::AwaitingApproval->value, PurchaseOrderState::Cancelled->value];

        $orders = DB::table('purchase_orders')
            ->where('vendor_id', $vendor->getKey())
            ->whereNotIn('state', $excluded)
            ->whereNull('deleted_at')
            ->whereBetween('order_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('COUNT(*) AS orders')
            ->selectRaw('SUM(CASE WHEN fully_received_at IS NOT NULL THEN 1 ELSE 0 END) AS received_orders')
            ->selectRaw('SUM(CASE WHEN fully_received_at IS NOT NULL AND DATE(fully_received_at) <= expected_date THEN 1 ELSE 0 END) AS on_time_orders')
            ->first();

        $lines = DB::table('purchase_order_lines')
            ->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_lines.purchase_order_id')
            ->where('purchase_orders.vendor_id', $vendor->getKey())
            ->whereNotIn('purchase_orders.state', $excluded)
            ->whereNull('purchase_orders.deleted_at')
            ->whereNull('purchase_order_lines.deleted_at')
            ->whereBetween('purchase_orders.order_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('SUM(purchase_order_lines.qty_base) AS ordered_qty')
            ->selectRaw('SUM(purchase_order_lines.qty_received_base) AS received_qty')
            ->selectRaw('SUM(purchase_order_lines.qty_cancelled_base) AS cancelled_qty')
            ->selectRaw('AVG(purchase_order_lines.cost_increase_percent) AS average_price_change')
            ->first();

        $orderCount = (int) ($orders->orders ?? 0);
        $receivedOrders = (int) ($orders->received_orders ?? 0);
        $orderedQty = (float) ($lines->ordered_qty ?? 0);

        return [
            'orders' => $orderCount,
            'on_time_percent' => $receivedOrders > 0 ? round((int) $orders->on_time_orders / $receivedOrders * 100, 1) : null,
            'fill_rate_percent' => $orderedQty > 0 ? round((float) $lines->received_qty / $orderedQty * 100, 1) : null,
            'price_change_percent' => $lines?->average_price_change !== null ? round((float) $lines->average_price_change, 1) : null,
            'rejected_qty_percent' => $orderedQty > 0 ? round((float) $lines->cancelled_qty / $orderedQty * 100, 1) : null,
        ];
    }
}
