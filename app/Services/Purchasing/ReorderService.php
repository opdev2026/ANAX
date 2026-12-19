<?php

namespace App\Services\Purchasing;

use App\Enums\MovementType;
use App\Enums\ProductStatus;
use App\Enums\ReorderSuggestionStatus;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\ReorderSuggestion;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Alerts\ManagerAlertService;
use App\Settings\PurchasingSettings;
use Carbon\CarbonInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The reorder list (spec 05 §2 step 1): products whose available plus on-order stock, less backorders, has reached
 * the reorder point, each with a suggested quantity rounded up to the purchase unit. Converting the list makes one
 * draft purchase order per vendor and warehouse.
 */
class ReorderService
{
    private const int CHUNK = 500;

    public function __construct(
        private VendorPriceService $prices,
        private ManagerAlertService $alerts,
        private PurchaseOrderService $purchaseOrders,
    ) {}

    /**
     * Rebuilds today's list. Open suggestions for today are replaced; converted and dismissed ones are kept, and their
     * products are not suggested again today. Work is a fixed number of queries whatever the product count.
     *
     * @return int Number of open suggestions written.
     */
    public function generate(?CarbonInterface $today = null): int
    {
        $today = ($today ?? now())->copy()->startOfDay();
        $settings = app(PurchasingSettings::class);
        $velocity = $this->averageDailySales($today, (int) $settings->sales_velocity_days);

        return DB::transaction(function () use ($today, $settings, $velocity): int {
            $decidedKeys = ReorderSuggestion::query()
                ->where('generated_on', $today->toDateString())
                ->where('status', '!=', ReorderSuggestionStatus::Open->value)
                ->get(['product_id', 'product_variant_id', 'warehouse_id'])
                ->mapWithKeys(fn (ReorderSuggestion $row): array => [$this->key($row->product_id, $row->product_variant_id, $row->warehouse_id) => true]);

            ReorderSuggestion::query()
                ->where('generated_on', $today->toDateString())
                ->where('status', ReorderSuggestionStatus::Open->value)
                ->forceDelete();

            $candidates = $this->candidates();
            $productIds = $candidates->pluck('product_id')->unique()->values()->all();
            $sources = $this->prices->preferredSourcesFor($productIds, $today);
            $vendorLeadTimes = Vendor::query()->whereIn('id', $sources->pluck('vendor_id')->unique())->pluck('lead_time_days', 'id');
            $units = ProductUnit::query()->whereIn('product_id', $productIds)->get()->keyBy('id');
            $defaultUnits = $units->where('is_default_purchase', true)->keyBy('product_id');

            $rows = [];

            foreach ($candidates as $candidate) {
                $key = $this->key($candidate->product_id, $candidate->product_variant_id, $candidate->warehouse_id);

                if ($decidedKeys->has($key)) {
                    continue;
                }

                $projected = (float) $candidate->qty_available + (float) $candidate->qty_on_order - (float) $candidate->qty_backordered;
                $reorderPoint = (float) $candidate->reorder_point_qty;

                if ($projected > $reorderPoint) {
                    continue;
                }

                $source = $sources->get((int) $candidate->product_id);
                $unit = $source !== null ? $units->get($source['product_unit_id']) : $defaultUnits->get((int) $candidate->product_id);

                if ($unit === null || (float) $unit->factor <= 0) {
                    continue;
                }

                $dailySales = (float) ($velocity[$key] ?? 0.0);
                $leadTime = (int) ($source !== null ? ($vendorLeadTimes[$source['vendor_id']] ?? 0) : 0);
                $maxStock = $candidate->max_stock_qty !== null ? (float) $candidate->max_stock_qty : $reorderPoint;

                $target = max($maxStock - $projected, $dailySales * ($leadTime + (int) $settings->review_days));

                if ($target <= 0) {
                    continue;
                }

                $factor = (float) $unit->factor;
                $uomQty = ceil($target / $factor);

                if ($source !== null && $source['min_order_qty'] !== null) {
                    $uomQty = max($uomQty, ceil($source['min_order_qty']));
                }

                $uomQty = max(1.0, $uomQty);

                $rows[] = [
                    'product_id' => $candidate->product_id,
                    'product_variant_id' => $candidate->product_variant_id,
                    'warehouse_id' => $candidate->warehouse_id,
                    'vendor_id' => $source['vendor_id'] ?? null,
                    'qty_available' => round((float) $candidate->qty_available, 4),
                    'qty_on_order' => round((float) $candidate->qty_on_order, 4),
                    'qty_backordered' => round((float) $candidate->qty_backordered, 4),
                    'reorder_point' => round($reorderPoint, 4),
                    'avg_daily_sales' => round($dailySales, 4),
                    'suggested_qty_base' => round($uomQty * $factor, 4),
                    'suggested_unit_id' => $unit->getKey(),
                    'suggested_uom_qty' => $uomQty,
                    'status' => ReorderSuggestionStatus::Open->value,
                    'generated_on' => $today->toDateString(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }

            foreach (array_chunk($rows, self::CHUNK) as $chunk) {
                ReorderSuggestion::query()->insert($chunk);
            }

            if ($rows !== []) {
                $this->alerts->notifyManagersAndOwners('Low stock', count($rows).' product(s) have reached their reorder point. Review the reorder list.');
            }

            return count($rows);
        });
    }

    /**
     * Sets the quantity of one open suggestion, in its purchase unit.
     *
     * @throws AuthorizationException
     */
    public function updateSuggestedQuantity(User $actor, ReorderSuggestion $suggestion, float $uomQty): ReorderSuggestion
    {
        Gate::forUser($actor)->authorize('convert_reorder_suggestions');

        $suggestion->loadMissing('suggestedUnit');
        $factor = (float) $suggestion->suggestedUnit->factor;
        $uomQty = max(1.0, ceil($uomQty));

        $suggestion->forceFill([
            'suggested_uom_qty' => $uomQty,
            'suggested_qty_base' => round($uomQty * $factor, 4),
        ])->save();

        return $suggestion;
    }

    /**
     * @param  Collection<int, ReorderSuggestion>  $suggestions
     *
     * @throws AuthorizationException
     */
    public function dismiss(User $actor, Collection $suggestions): int
    {
        Gate::forUser($actor)->authorize('convert_reorder_suggestions');

        return ReorderSuggestion::query()
            ->whereKey($suggestions->modelKeys())
            ->where('status', ReorderSuggestionStatus::Open->value)
            ->update(['status' => ReorderSuggestionStatus::Dismissed->value, 'updated_at' => now()]);
    }

    /**
     * One draft purchase order per vendor and warehouse. A vendor that cannot take orders (on hold, expired agreement)
     * is reported and left open rather than stopping the others.
     *
     * @param  Collection<int, ReorderSuggestion>  $suggestions
     * @return array{orders: list<PurchaseOrder>, skipped: list<string>}
     *
     * @throws AuthorizationException
     */
    public function createPurchaseOrders(User $actor, Collection $suggestions): array
    {
        Gate::forUser($actor)->authorize('convert_reorder_suggestions');

        $open = ReorderSuggestion::query()
            ->with(['product:id,name,sku', 'vendor:id,legal_name', 'warehouse:id,name'])
            ->whereKey($suggestions->modelKeys())
            ->where('status', ReorderSuggestionStatus::Open->value)
            ->get();

        $skipped = [];
        $orders = [];

        foreach ($open->whereNull('vendor_id') as $suggestion) {
            $skipped[] = ($suggestion->product->sku ?? 'Product '.$suggestion->product_id).': no preferred vendor.';
        }

        $groups = $open->whereNotNull('vendor_id')->groupBy(fn (ReorderSuggestion $suggestion): string => $suggestion->vendor_id.'-'.$suggestion->warehouse_id);

        foreach ($groups as $group) {
            /** @var ReorderSuggestion $first */
            $first = $group->first();

            try {
                $order = $this->purchaseOrders->create(
                    $actor,
                    [
                        'vendor_id' => $first->vendor_id,
                        'warehouse_id' => $first->warehouse_id,
                        'type' => 'regular',
                    ],
                    $group->map(fn (ReorderSuggestion $suggestion): array => [
                        'product_id' => $suggestion->product_id,
                        'product_variant_id' => $suggestion->product_variant_id,
                        'product_unit_id' => $suggestion->suggested_unit_id,
                        'uom_qty' => (float) $suggestion->suggested_uom_qty,
                    ])->values()->all(),
                );

                ReorderSuggestion::query()
                    ->whereKey($group->modelKeys())
                    ->update([
                        'status' => ReorderSuggestionStatus::Converted->value,
                        'purchase_order_id' => $order->getKey(),
                        'updated_at' => now(),
                    ]);

                $orders[] = $order;
            } catch (PurchasingException $exception) {
                $skipped[] = "{$first->vendor->legal_name}: {$exception->getMessage()}";
            }
        }

        return ['orders' => $orders, 'skipped' => $skipped];
    }

    /**
     * Summary rows (one per product x variant x warehouse) of products that have a reorder point.
     *
     * @return Collection<int, object>
     */
    private function candidates(): Collection
    {
        $rows = collect();

        DB::table('product_stock_summaries')
            ->join('products', 'products.id', '=', 'product_stock_summaries.product_id')
            ->where('products.status', ProductStatus::Active->value)
            ->whereNull('products.deleted_at')
            ->whereNull('product_stock_summaries.deleted_at')
            ->whereNotNull('products.reorder_point_qty')
            ->orderBy('product_stock_summaries.id')
            ->select([
                'product_stock_summaries.id',
                'product_stock_summaries.product_id',
                'product_stock_summaries.product_variant_id',
                'product_stock_summaries.warehouse_id',
                'product_stock_summaries.qty_available',
                'product_stock_summaries.qty_on_order',
                'product_stock_summaries.qty_backordered',
                'products.reorder_point_qty',
                'products.max_stock_qty',
            ])
            ->chunkById(self::CHUNK, function ($chunk) use ($rows): void {
                foreach ($chunk as $row) {
                    $rows->push($row);
                }
            }, 'product_stock_summaries.id', 'id');

        return $rows;
    }

    /**
     * Average shipped and sold quantity per day over the window, keyed by product|variant|warehouse. One aggregate query.
     *
     * @return array<string, float>
     */
    private function averageDailySales(CarbonInterface $today, int $days): array
    {
        $days = max(1, $days);

        return StockMovement::query()
            ->whereIn('type', [MovementType::Shipment->value, MovementType::PosSale->value])
            ->where('occurred_at', '>=', $today->copy()->subDays($days))
            ->groupBy('product_id', 'product_variant_id', 'warehouse_id')
            ->selectRaw('product_id, product_variant_id, warehouse_id, SUM(ABS(qty)) AS sold_qty')
            ->get()
            ->mapWithKeys(fn (StockMovement $row): array => [
                $this->key($row->product_id, $row->product_variant_id, $row->warehouse_id) => (float) $row->getAttribute('sold_qty') / $days,
            ])
            ->all();
    }

    private function key(?int $productId, ?int $variantId, ?int $warehouseId): string
    {
        return ($productId ?? 0).'|'.($variantId ?? 0).'|'.($warehouseId ?? 0);
    }
}
