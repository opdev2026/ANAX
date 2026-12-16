<?php

namespace App\Services\Pricing;

use App\Enums\ApprovalRuleKey;
use App\Enums\PriceAdjustmentMode;
use App\Enums\PriceApprovalStatus;
use App\Models\PriceBreak;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\Approvals\ApprovalService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Price maintenance. Prices are never edited in place: a change closes the open row and adds a new effective row.
 */
class PriceService
{
    public function __construct(private ApprovalService $approvals) {}

    /**
     * @param  list<array{min_qty: float|string, price_cents: int}>  $breaks
     *
     * @throws InvalidArgumentException when the unit does not belong to the product
     */
    public function setPrice(
        PriceList $priceList,
        Product $product,
        ProductUnit $unit,
        int $priceCents,
        \DateTimeInterface $effectiveFrom,
        array $breaks = [],
        ?ProductVariant $variant = null,
        ?User $actor = null,
    ): PriceListItem {
        if ((int) $unit->product_id !== $product->getKey()) {
            throw new InvalidArgumentException('The unit does not belong to this product.');
        }

        return DB::transaction(function () use ($priceList, $product, $unit, $priceCents, $effectiveFrom, $breaks, $variant, $actor): PriceListItem {
            $from = Carbon::instance($effectiveFrom)->startOfDay();

            $costCents = $this->costPerUnit($product, $unit);
            $belowCost = $costCents !== null && $priceCents < $costCents;

            if ($belowCost && $actor === null) {
                throw new InvalidArgumentException('A price below cost needs the user who requests its approval.');
            }

            // A below-cost change waits for approval; the current price stays in force until then.
            if (! $belowCost) {
                $this->closeOpenRows($priceList, $product, $unit, $variant, $from);
            }

            $item = PriceListItem::query()->create([
                'price_list_id' => $priceList->getKey(),
                'product_id' => $product->getKey(),
                'product_variant_id' => $variant?->getKey(),
                'product_unit_id' => $unit->getKey(),
                'price_cents' => $priceCents,
                'effective_from' => $from->toDateString(),
                'effective_to' => null,
                'approval_status' => $belowCost ? PriceApprovalStatus::Pending : PriceApprovalStatus::Approved,
                'created_by' => $actor?->getKey(),
            ]);

            foreach ($breaks as $break) {
                PriceBreak::query()->create([
                    'price_list_item_id' => $item->getKey(),
                    'min_qty' => $break['min_qty'],
                    'price_cents' => $break['price_cents'],
                ]);
            }

            if ($belowCost) {
                $this->approvals->request(
                    subject: $item,
                    rule: ApprovalRuleKey::PriceBelowCost,
                    requester: $actor,
                    valueCents: $priceCents,
                    percent: null,
                    context: [
                        'product_id' => $product->getKey(),
                        'product_unit_id' => $unit->getKey(),
                        'cost_cents' => $costCents,
                        'price_cents' => $priceCents,
                    ],
                );
            }

            return $item->refresh();
        });
    }

    /**
     * Changes the current prices of the given rows by a percent or a fixed amount. Each row gets a new effective row
     * (with its breaks changed the same way). Rows below cost go through approval, like any other price.
     *
     * @param  Collection<int, PriceListItem>  $currentItems
     * @return int Number of prices changed.
     */
    public function adjustItems(
        Collection $currentItems,
        PriceAdjustmentMode $mode,
        float|int $amount,
        \DateTimeInterface $effectiveFrom,
        User $actor,
    ): int {
        if ($currentItems->isEmpty()) {
            return 0;
        }

        $currentItems->loadMissing(['priceList', 'product', 'unit', 'variant', 'breaks']);

        foreach ($currentItems as $item) {
            $newPrice = $this->adjusted((int) $item->price_cents, $mode, $amount);

            $breaks = $item->breaks->map(fn (PriceBreak $break): array => [
                'min_qty' => $break->min_qty,
                'price_cents' => $break->price_cents === null ? null : $this->adjusted((int) $break->price_cents, $mode, $amount),
            ])->all();

            $this->setPrice(
                priceList: $item->priceList,
                product: $item->product,
                unit: $item->unit,
                priceCents: $newPrice,
                effectiveFrom: $effectiveFrom,
                breaks: $breaks,
                variant: $item->variant,
                actor: $actor,
            );
        }

        return $currentItems->count();
    }

    /**
     * Copies the current prices of one list into another (optionally adjusted).
     */
    public function copyFromList(
        PriceList $target,
        PriceList $source,
        PriceAdjustmentMode $mode,
        float|int $amount,
        \DateTimeInterface $effectiveFrom,
        User $actor,
    ): int {
        $items = PriceListItem::query()
            ->where('price_list_id', $source->getKey())
            ->approved()
            ->whereNull('effective_to')
            ->get();

        $items->loadMissing(['product', 'unit', 'variant', 'breaks']);

        $copied = 0;

        foreach ($items as $item) {
            $this->setPrice(
                priceList: $target,
                product: $item->product,
                unit: $item->unit,
                priceCents: $this->adjusted((int) $item->price_cents, $mode, $amount),
                effectiveFrom: $effectiveFrom,
                breaks: $item->breaks->map(fn (PriceBreak $break): array => [
                    'min_qty' => $break->min_qty,
                    'price_cents' => $break->price_cents === null ? null : $this->adjusted((int) $break->price_cents, $mode, $amount),
                ])->all(),
                variant: $item->variant,
                actor: $actor,
            );
            $copied++;
        }

        return $copied;
    }

    /**
     * Applies the owner's decision on a below-cost price: approved replaces the current price from its effective date,
     * rejected leaves the current price in force.
     */
    public function applyApprovalDecision(PriceListItem $item, bool $approved): void
    {
        DB::transaction(function () use ($item, $approved): void {
            if ($approved) {
                $item->loadMissing(['priceList', 'product', 'unit', 'variant']);

                $this->closeOpenRows($item->priceList, $item->product, $item->unit, $item->variant, $item->effective_from->copy()->startOfDay(), exceptItemId: $item->getKey());
            }

            $item->forceFill([
                'approval_status' => $approved ? PriceApprovalStatus::Approved : PriceApprovalStatus::Rejected,
            ])->save();
        });
    }

    /**
     * Closes open-ended approved rows that start before the new one (history is kept).
     */
    private function closeOpenRows(PriceList $priceList, Product $product, ProductUnit $unit, ?ProductVariant $variant, Carbon $from, ?int $exceptItemId = null): void
    {
        PriceListItem::query()
            ->when($exceptItemId !== null, fn ($rows) => $rows->whereKeyNot($exceptItemId))
            ->where('price_list_id', $priceList->getKey())
            ->where('product_id', $product->getKey())
            ->where('product_unit_id', $unit->getKey())
            ->when(
                $variant !== null,
                fn ($rows) => $rows->where('product_variant_id', $variant->getKey()),
                fn ($rows) => $rows->whereNull('product_variant_id'),
            )
            ->approved()
            ->whereNull('effective_to')
            ->where('effective_from', '<', $from->toDateString())
            ->get()
            ->each(fn (PriceListItem $open) => $open->forceFill([
                'effective_to' => $from->copy()->subDay()->toDateString(),
            ])->save());
    }

    /**
     * Cost of one unit (standard cost x factor), or null when the product has no cost yet.
     */
    private function costPerUnit(Product $product, ProductUnit $unit): ?int
    {
        if ($product->standard_cost_cents === null) {
            return null;
        }

        return (int) round($product->standard_cost_cents * (float) $unit->factor);
    }

    private function adjusted(int $cents, PriceAdjustmentMode $mode, float|int $amount): int
    {
        $result = match ($mode) {
            PriceAdjustmentMode::Percent => (int) round($cents * (1 + ((float) $amount) / 100)),
            PriceAdjustmentMode::Fixed => $cents + (int) round((float) $amount),
        };

        return max(0, $result);
    }
}
