<?php

namespace App\Services\Closeout;

use App\Enums\CloseoutAction;
use App\Enums\DisposalType;
use App\Enums\LotStage;
use App\Enums\MovementType;
use App\Enums\ReasonCodeType;
use App\Enums\StockStatus;
use App\Models\CloseoutReview;
use App\Models\CloseoutReviewLine;
use App\Models\Location;
use App\Models\Lot;
use App\Models\Product;
use App\Models\ReasonCode;
use App\Models\StockBalance;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Alerts\ManagerAlertService;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Expiry\LotStagingService;
use App\Services\InventoryControl\DisposalService;
use App\Services\InventoryControl\KitService;
use App\Services\Pricing\MarkdownService;
use App\Settings\InventorySettings;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * The weekly closeout review. generate() lists short-dated lots and slow-moving products with a suggested action. A
 * manager chooses an action per line (choose), then carries it out (apply), and finally completes the review. Each
 * action goes through the service that owns its documents: markdowns, lot stage, kit builds, disposals.
 */
class CloseoutReviewService
{
    /** Movements that count as a sale for the slow-moving list. */
    public const array SALE_MOVEMENT_TYPES = [
        MovementType::Pick,
        MovementType::Shipment,
        MovementType::PosSale,
    ];

    public function __construct(
        private MarkdownService $markdowns,
        private LotStagingService $staging,
        private KitService $kits,
        private DisposalService $disposals,
        private ManagerAlertService $alerts,
    ) {}

    /**
     * Generates the review for the week of the given day. Returns null when the week already has one for the warehouse.
     */
    public function generate(CarbonInterface $day, ?Warehouse $warehouse = null): ?CloseoutReview
    {
        $weekStart = $day->copy()->startOfWeek(CarbonInterface::MONDAY)->toDateString();

        $exists = CloseoutReview::query()
            ->whereDate('week_starting', $weekStart)
            ->when(
                $warehouse !== null,
                fn (Builder $reviews) => $reviews->where('warehouse_id', $warehouse?->getKey()),
                fn (Builder $reviews) => $reviews->whereNull('warehouse_id'),
            )
            ->exists();

        if ($exists) {
            return null;
        }

        return DB::transaction(function () use ($weekStart, $warehouse): CloseoutReview {
            $review = CloseoutReview::query()->create([
                'week_starting' => $weekStart,
                'warehouse_id' => $warehouse?->getKey(),
                'state' => CloseoutReview::STATE_OPEN,
            ]);

            $this->addLotLines($review, $warehouse);
            $slowMovers = $this->addSlowMoverLines($review, $warehouse);

            if ($slowMovers > 0) {
                $this->alerts->notifyRoles(
                    ['owner', 'manager'],
                    'Slow-moving stock',
                    "{$slowMovers} products have not sold in ".app(InventorySettings::class)->slow_moving_days.' days.',
                );
            }

            return $review->refresh();
        });
    }

    /**
     * Products without expiry, holding stock, with no sale for the slow-moving window (or never sold).
     *
     * @return Builder<Product>
     */
    public function slowMoverQuery(?Warehouse $warehouse = null): Builder
    {
        $saleTypes = array_map(fn (MovementType $type): string => $type->value, self::SALE_MOVEMENT_TYPES);

        $lastSale = StockMovement::query()
            ->selectRaw('product_id, MAX(occurred_at) AS last_sale_at')
            ->whereIn('type', $saleTypes)
            ->groupBy('product_id');

        $cutoff = now()->subDays(app(InventorySettings::class)->slow_moving_days);

        return Product::query()
            ->where('is_expiry_tracked', false)
            ->whereHas('stockBalances', fn (Builder $balances) => $this->onHandBalances($balances, $warehouse))
            ->leftJoinSub($lastSale, 'sales', 'sales.product_id', '=', 'products.id')
            ->where(fn (Builder $neverOrOld) => $neverOrOld
                ->whereNull('sales.last_sale_at')
                ->orWhere('sales.last_sale_at', '<', $cutoff))
            ->select('products.*')
            ->addSelect('sales.last_sale_at')
            ->withSum(['stockBalances as on_hand_qty' => fn (Builder $balances) => $this->onHandBalances($balances, $warehouse)], 'qty_on_hand');
    }

    /**
     * Records the manager's choice on a line. No stock or document moves until apply().
     *
     * @throws ExpiryCloseoutException
     */
    public function choose(User $user, CloseoutReviewLine $line, CloseoutAction $action, ?float $percent = null, ?int $newPriceCents = null, array $targetCustomerIds = [], ?string $note = null): CloseoutReviewLine
    {
        Gate::forUser($user)->authorize('decide_closeout_review');

        $line->loadMissing('review', 'lot.product.baseUnit', 'product.baseUnit');

        if ($line->review->state === CloseoutReview::STATE_COMPLETED) {
            throw ExpiryCloseoutException::reviewCompleted();
        }

        if ($line->result_type !== null) {
            throw ExpiryCloseoutException::lineAlreadyDecided();
        }

        $price = $newPriceCents;

        if (in_array($action, [CloseoutAction::Markdown, CloseoutAction::MoveToCloseout], true) && $price === null && $percent !== null) {
            $list = $this->markdowns->listBasePriceForProduct($line->product);

            if ($list === null) {
                throw ExpiryCloseoutException::noPriceBase($line->lot?->lot_number ?? $line->product->sku);
            }

            $price = (int) round($list * (1 - $percent / 100));
        }

        if ($price !== null && $price <= 0) {
            throw ExpiryCloseoutException::invalidPrice();
        }

        $line->forceFill([
            'chosen_action' => $action,
            'new_price_cents' => $price,
            'target_customer_ids' => $targetCustomerIds === [] ? null : array_values($targetCustomerIds),
            'note' => $note,
        ])->save();

        return $line->refresh();
    }

    /**
     * Carries out the chosen action on a line and links the document it created. Offers and vendor returns record the
     * decision only: Phases 09 and 12 create their documents from the line.
     *
     * @throws ExpiryCloseoutException
     */
    public function apply(User $user, CloseoutReviewLine $line, ?Product $kit = null, ?float $kitQty = null): CloseoutReviewLine
    {
        Gate::forUser($user)->authorize('decide_closeout_review');

        $line->loadMissing('review', 'lot.product.baseUnit', 'product.baseUnit');

        if ($line->review->state === CloseoutReview::STATE_COMPLETED) {
            throw ExpiryCloseoutException::reviewCompleted();
        }

        $action = $line->chosen_action ?? throw ExpiryCloseoutException::noChoiceMade();

        if ($line->result_id !== null && in_array($action, [CloseoutAction::Markdown, CloseoutAction::MoveToCloseout, CloseoutAction::Bundle, CloseoutAction::Donate, CloseoutAction::Destroy], true)) {
            throw ExpiryCloseoutException::lineAlreadyDecided();
        }

        return DB::transaction(function () use ($user, $line, $action, $kit, $kitQty): CloseoutReviewLine {
            $result = match ($action) {
                CloseoutAction::KeepPrice, CloseoutAction::OfferToCustomers, CloseoutAction::ReturnToVendor => null,
                CloseoutAction::Markdown => $this->markdown($user, $line),
                CloseoutAction::MoveToCloseout => $this->moveToCloseout($user, $line),
                CloseoutAction::Bundle => $this->bundle($user, $line, $kit, $kitQty),
                CloseoutAction::Donate => $this->disposal($user, $line, DisposalType::Donation, 'DONATION'),
                CloseoutAction::Destroy => $this->disposal($user, $line, DisposalType::Disposal, 'EXPIRED'),
            };

            $line->forceFill([
                'result_type' => $result?->getMorphClass(),
                'result_id' => $result?->getKey(),
            ])->save();

            return $line->refresh();
        });
    }

    /**
     * Completes the review. Lines without a choice stay undecided and show in the completed percentage.
     *
     * @throws ExpiryCloseoutException
     */
    public function complete(User $user, CloseoutReview $review): CloseoutReview
    {
        Gate::forUser($user)->authorize('decide_closeout_review');

        return DB::transaction(function () use ($user, $review): CloseoutReview {
            $locked = CloseoutReview::query()->whereKey($review->getKey())->lockForUpdate()->firstOrFail();

            if ($locked->state === CloseoutReview::STATE_COMPLETED) {
                throw ExpiryCloseoutException::reviewCompleted();
            }

            $locked->forceFill([
                'state' => CloseoutReview::STATE_COMPLETED,
                'reviewed_by' => $user->getKey(),
                'completed_at' => now(),
            ])->save();

            return $locked->refresh();
        });
    }

    private function markdown(User $user, CloseoutReviewLine $line): Model
    {
        $lot = $this->requireLot($line);

        return $this->markdowns->applyManual($user, $lot, null, $line->new_price_cents, $line);
    }

    private function moveToCloseout(User $user, CloseoutReviewLine $line): ?Model
    {
        $lot = $this->requireLot($line);

        $this->staging->moveToCloseout($user, $lot, $line->new_price_cents ?? $line->current_price_cents);

        return null;
    }

    private function bundle(User $user, CloseoutReviewLine $line, ?Product $kit, ?float $kitQty): Model
    {
        $this->requireLot($line);

        if ($kit === null) {
            throw ExpiryCloseoutException::kitRequired();
        }

        return $this->kits->draftBuild($user, $kit, $kitQty ?? (float) $line->qty_base, $this->stockLocation($line->lot));
    }

    private function disposal(User $user, CloseoutReviewLine $line, DisposalType $type, string $reasonCode): Model
    {
        $lot = $this->requireLot($line);
        $location = $this->stockLocation($lot);

        $reason = ReasonCode::query()
            ->where('type', ReasonCodeType::Disposal->value)
            ->where('code', $reasonCode)
            ->first();

        return $this->disposals->createWithLines($user, [
            'type' => $type,
            'warehouse_id' => $location->warehouse_id,
            'reason_code_id' => $reason?->getKey(),
            'notes' => "From closeout review {$line->review->number}",
        ], [[
            'product_id' => $lot->product_id,
            'lot_id' => $lot->getKey(),
            'location_id' => $location->getKey(),
            'qty_base' => (float) $line->qty_base,
        ]]);
    }

    private function requireLot(CloseoutReviewLine $line): Lot
    {
        return $line->lot ?? throw ExpiryCloseoutException::actionNeedsLot();
    }

    /**
     * The bin holding the most of this lot's sellable stock: where a disposal or kit build draws from.
     */
    private function stockLocation(Lot $lot): Location
    {
        $balance = StockBalance::query()
            ->where('lot_id', $lot->getKey())
            ->where('status', StockStatus::Available->value)
            ->where('qty_on_hand', '>', 0)
            ->orderByDesc('qty_on_hand')
            ->orderBy('id')
            ->first();

        if ($balance === null) {
            throw ExpiryCloseoutException::noStockAt($lot->lot_number);
        }

        return Location::query()->findOrFail($balance->location_id);
    }

    /**
     * One line per sellable lot that is short-dated or in closeout. Suggests a closeout move for a lot that is not yet in
     * closeout but has reached its threshold, otherwise a markdown.
     */
    private function addLotLines(CloseoutReview $review, ?Warehouse $warehouse): void
    {
        Lot::query()
            ->with(['product.category', 'product.baseUnit'])
            ->withSum(['balances as stock_qty' => fn (Builder $balances) => $this->availableBalances($balances, $warehouse)], 'qty_on_hand')
            ->whereIn('stage', [LotStage::ShortDated->value, LotStage::Closeout->value])
            ->whereNotNull('expires_on')
            ->whereHas('balances', fn (Builder $balances) => $this->availableBalances($balances, $warehouse))
            ->orderBy('expires_on')
            ->orderBy('id')
            ->chunkById(200, function (Collection $lots) use ($review): void {
                foreach ($lots as $lot) {
                    $suggested = $lot->stage !== LotStage::Closeout
                        && $lot->stageFor($lot->days_to_expiry, $lot->product?->category) === LotStage::Closeout
                            ? CloseoutAction::MoveToCloseout
                            : CloseoutAction::Markdown;

                    $review->lines()->create([
                        'lot_id' => $lot->getKey(),
                        'product_id' => $lot->product_id,
                        'qty_base' => (float) $lot->stock_qty,
                        'unit_cost_cents' => (int) $lot->unit_cost_cents,
                        'current_price_cents' => $lot->effectiveBasePriceCents() ?? $this->markdowns->listBasePriceCents($lot),
                        'days_to_expiry' => $lot->days_to_expiry,
                        'days_without_sale' => null,
                        'suggested_action' => $suggested,
                    ]);
                }
            });
    }

    /**
     * One line per slow-moving product. Returns how many were listed.
     */
    private function addSlowMoverLines(CloseoutReview $review, ?Warehouse $warehouse): int
    {
        $listed = 0;

        $this->slowMoverQuery($warehouse)
            ->with('baseUnit')
            ->chunkById(200, function (Collection $products) use ($review, &$listed): void {
                foreach ($products as $product) {
                    $lastSaleAt = $product->last_sale_at === null ? null : Carbon::parse($product->last_sale_at);

                    $review->lines()->create([
                        'lot_id' => null,
                        'product_id' => $product->getKey(),
                        'qty_base' => (float) $product->on_hand_qty,
                        'unit_cost_cents' => (int) $product->average_cost_cents,
                        'current_price_cents' => $this->markdowns->listBasePriceForProduct($product),
                        'days_to_expiry' => null,
                        'days_without_sale' => $lastSaleAt === null ? null : (int) $lastSaleAt->diffInDays(now()),
                        'suggested_action' => CloseoutAction::Markdown,
                    ]);

                    $listed++;
                }
            });

        return $listed;
    }

    /**
     * @param  Builder<StockBalance>  $balances
     * @return Builder<StockBalance>
     */
    private function availableBalances(Builder $balances, ?Warehouse $warehouse): Builder
    {
        return $balances
            ->where('status', StockStatus::Available->value)
            ->where('qty_on_hand', '>', 0)
            ->when($warehouse !== null, fn (Builder $query) => $query->where('warehouse_id', $warehouse?->getKey()));
    }

    /**
     * @param  Builder<StockBalance>  $balances
     * @return Builder<StockBalance>
     */
    private function onHandBalances(Builder $balances, ?Warehouse $warehouse): Builder
    {
        return $balances
            ->where('qty_on_hand', '>', 0)
            ->when($warehouse !== null, fn (Builder $query) => $query->where('warehouse_id', $warehouse?->getKey()));
    }
}
