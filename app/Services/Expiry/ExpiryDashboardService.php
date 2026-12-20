<?php

namespace App\Services\Expiry;

use App\Enums\AgingBucket;
use App\Enums\LotStage;
use App\Models\Lot;
use App\Models\StockBalance;
use App\Services\Closeout\CloseoutReviewService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Figures for the expiry dashboard: quantity and value by stage, quantity by aging bucket, lots expiring in the next 30
 * days and the count of slow movers. Every figure is one or two aggregate queries, whatever the number of lots.
 */
class ExpiryDashboardService
{
    public function __construct(private CloseoutReviewService $closeout) {}

    /**
     * @return array{
     *     stages: list<array{stage: LotStage, qty: float, value_cents: int}>,
     *     aging: array<string, float>,
     *     expiring: Collection<int, Lot>,
     *     slow_movers: int
     * }
     */
    public function summary(): array
    {
        return [
            'stages' => $this->stages(),
            'aging' => $this->aging(),
            'expiring' => $this->expiringWithin(30),
            'slow_movers' => $this->closeout->slowMoverQuery()->count(),
        ];
    }

    /**
     * @return list<array{stage: LotStage, qty: float, value_cents: int}>
     */
    public function stages(): array
    {
        return StockBalance::query()
            ->join('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->where('stock_balances.qty_on_hand', '>', 0)
            ->groupBy('lots.stage')
            ->selectRaw('lots.stage AS stage, SUM(stock_balances.qty_on_hand) AS qty, SUM(stock_balances.qty_on_hand * lots.unit_cost_cents) AS value_cents')
            ->get()
            ->map(fn ($row): array => [
                'stage' => LotStage::tryFrom((string) $row->stage) ?? LotStage::Available,
                'qty' => (float) $row->qty,
                'value_cents' => (int) round((float) $row->value_cents),
            ])
            ->values()
            ->all();
    }

    /**
     * Quantity on hand per aging bucket (AgingBucket value => qty). Lots without an expiry date are in no_expiry.
     *
     * @return array<string, float>
     */
    public function aging(): array
    {
        $today = now()->toDateString();
        $in30 = now()->addDays(30)->toDateString();
        $in90 = now()->addDays(90)->toDateString();
        $in180 = now()->addDays(180)->toDateString();

        $sum = fn (string $condition): string => "COALESCE(SUM(CASE WHEN {$condition} THEN stock_balances.qty_on_hand ELSE 0 END), 0)";

        $row = StockBalance::query()
            ->join('lots', 'lots.id', '=', 'stock_balances.lot_id')
            ->where('stock_balances.qty_on_hand', '>', 0)
            ->selectRaw(implode(', ', [
                $sum('lots.expires_on IS NULL').' AS no_expiry',
                $sum("lots.expires_on IS NOT NULL AND lots.expires_on < '{$today}'").' AS expired',
                $sum("lots.expires_on >= '{$today}' AND lots.expires_on <= '{$in30}'").' AS up_to_30',
                $sum("lots.expires_on > '{$in30}' AND lots.expires_on <= '{$in90}'").' AS from_31_to_90',
                $sum("lots.expires_on > '{$in90}' AND lots.expires_on <= '{$in180}'").' AS from_91_to_180',
                $sum("lots.expires_on > '{$in180}'").' AS over_180',
            ]))
            ->first();

        $buckets = [
            AgingBucket::NoExpiry->value => 'no_expiry',
            AgingBucket::Expired->value => 'expired',
            AgingBucket::UpTo30->value => 'up_to_30',
            AgingBucket::From31To90->value => 'from_31_to_90',
            AgingBucket::From91To180->value => 'from_91_to_180',
            AgingBucket::Over180->value => 'over_180',
        ];

        return collect($buckets)
            ->mapWithKeys(fn (string $column, string $bucket): array => [$bucket => (float) ($row?->{$column} ?? 0)])
            ->all();
    }

    /**
     * Dated lots with stock that expire within the given days, soonest first.
     *
     * @return Collection<int, Lot>
     */
    public function expiringWithin(int $days, int $limit = 25): Collection
    {
        return Lot::query()
            ->with('product')
            ->withSum(['balances as stock_qty' => fn (Builder $balances) => $balances->where('qty_on_hand', '>', 0)], 'qty_on_hand')
            ->whereNotNull('expires_on')
            ->whereBetween('expires_on', [now()->toDateString(), now()->addDays($days)->toDateString()])
            ->whereHas('balances', fn (Builder $balances) => $balances->where('qty_on_hand', '>', 0))
            ->orderBy('expires_on')
            ->orderBy('id')
            ->limit($limit)
            ->get();
    }
}
