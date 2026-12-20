<?php

namespace App\Services\Pricing;

use App\Enums\PriceListType;
use App\Models\Lot;
use App\Models\PriceList;
use App\Models\PriceListItem;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\ProductVariant;
use Illuminate\Support\Collection;

/**
 * Spec 6: customer list, then channel list, each followed by its parents; first list with a matching row wins.
 * Only approved rows in force on the date are used, and the quantity break is applied.
 *
 * Query count is constant: one query for the price lists, one for the candidate rows with their breaks. A lot passed in
 * with a markdown or closeout price is priced first, without any list lookup.
 */
class PriceResolver
{
    private const int MAX_PARENT_DEPTH = 20;

    public function resolve(
        Product $product,
        ProductUnit $unit,
        float|string $quantity,
        ?int $customerId,
        PriceListType $channel,
        \DateTimeInterface $date,
        ?ProductVariant $variant = null,
        ?Lot $lot = null,
    ): PriceQuote {
        // A lot with a markdown or closeout price sells at that price, ahead of customer and channel lists (Phase 08).
        if ($lot !== null && (int) $lot->product_id === (int) $product->getKey()) {
            $lotPrice = $lot->effectiveUnitPriceCents($unit);

            if ($lotPrice !== null) {
                $minimum = $product->min_price_cents === null ? null : (int) round($product->min_price_cents * (float) $unit->factor);

                return new PriceQuote(
                    productUnitId: $unit->getKey(),
                    unitPriceCents: $lotPrice,
                    priceListId: null,
                    priceListName: null,
                    source: $lot->currentMarkdown !== null ? 'markdown' : 'closeout',
                    appliedBreakMinQty: null,
                    minimumUnitPriceCents: $minimum,
                    isTaxInclusive: false,
                    channel: $channel,
                );
            }
        }

        $lists = $this->loadLists($customerId);
        $levels = $this->lookupOrder($lists, $customerId, $channel);

        if ($levels === []) {
            return PriceQuote::notFound($unit->getKey(), $channel);
        }

        $candidates = PriceListItem::query()
            ->whereIn('price_list_id', array_keys($levels))
            ->where('product_id', $product->getKey())
            ->where('product_unit_id', $unit->getKey())
            ->where(fn ($variantMatch) => $variant === null
                ? $variantMatch->whereNull('product_variant_id')
                : $variantMatch->whereNull('product_variant_id')->orWhere('product_variant_id', $variant->getKey()))
            ->approved()
            ->effectiveOn($date)
            ->with('breaks')
            ->get()
            ->groupBy('price_list_id');

        foreach ($levels as $listId => $level) {
            $item = $this->bestItem($candidates->get($listId, collect()), $variant);

            if ($item === null) {
                continue;
            }

            $list = $lists->get($listId);
            [$unitPrice, $appliedMinQty] = $this->priceForQuantity($item, (float) $quantity);
            $minimum = $product->min_price_cents === null ? null : (int) round($product->min_price_cents * (float) $unit->factor);

            return new PriceQuote(
                productUnitId: $unit->getKey(),
                unitPriceCents: $unitPrice,
                priceListId: $list->getKey(),
                priceListName: $list->name,
                source: $level,
                appliedBreakMinQty: $appliedMinQty,
                minimumUnitPriceCents: $minimum,
                isTaxInclusive: (bool) $list->is_tax_inclusive,
                channel: $channel,
            );
        }

        return PriceQuote::notFound($unit->getKey(), $channel);
    }

    /**
     * Price lists the lookup can touch: active, non-customer lists plus this customer's own list.
     *
     * @return Collection<int, PriceList>
     */
    private function loadLists(?int $customerId): Collection
    {
        return PriceList::query()
            ->where('is_active', true)
            ->where(function ($lists) use ($customerId): void {
                $lists->where(fn ($channelLists) => $channelLists
                    ->where('type', '!=', PriceListType::Customer->value)
                    ->whereNull('customer_id'));

                if ($customerId !== null) {
                    $lists->orWhere(fn ($customerLists) => $customerLists
                        ->where('type', PriceListType::Customer->value)
                        ->where('customer_id', $customerId));
                }
            })
            ->get(['id', 'name', 'type', 'customer_id', 'parent_price_list_id', 'is_tax_inclusive'])
            ->keyBy('id');
    }

    /**
     * Ordered lookup levels: list id => source label. Customer list first, then its parents; channel list, then its parents.
     *
     * @return array<int, 'customer'|'channel'|'parent'>
     */
    private function lookupOrder(Collection $lists, ?int $customerId, PriceListType $channel): array
    {
        $roots = [];

        if ($customerId !== null) {
            $roots['customer'] = $lists->first(fn (PriceList $list): bool => $list->type === PriceListType::Customer && (int) $list->customer_id === $customerId);
        }

        $roots['channel'] = $lists->first(fn (PriceList $list): bool => $list->type === $channel && $list->customer_id === null);

        $levels = [];

        foreach ($roots as $label => $root) {
            if ($root === null) {
                continue;
            }

            $current = $root;
            $depth = 0;

            while ($current !== null && ! array_key_exists($current->getKey(), $levels) && $depth < self::MAX_PARENT_DEPTH) {
                $levels[$current->getKey()] = $depth === 0 ? $label : 'parent';
                $current = $current->parent_price_list_id === null ? null : $lists->get($current->parent_price_list_id);
                $depth++;
            }
        }

        return $levels;
    }

    /**
     * Prefers a variant-specific row, then the latest effective date, then the latest row.
     */
    private function bestItem(Collection $items, ?ProductVariant $variant): ?PriceListItem
    {
        return $items
            ->sortBy([
                fn (PriceListItem $item): int => $variant !== null && $item->product_variant_id === $variant->getKey() ? 0 : 1,
                fn (PriceListItem $item): int => -$item->effective_from->getTimestamp(),
                fn (PriceListItem $item): int => -$item->getKey(),
            ])
            ->first();
    }

    /**
     * @return array{0: int, 1: ?float} Unit price in cents and the minimum quantity of the break applied.
     */
    private function priceForQuantity(PriceListItem $item, float $quantity): array
    {
        $break = $item->breaks
            ->filter(fn ($row): bool => $row->price_cents !== null && (float) ($row->min_qty ?? 0) <= $quantity)
            ->sortByDesc(fn ($row): float => (float) ($row->min_qty ?? 0))
            ->first();

        if ($break === null) {
            return [(int) $item->price_cents, null];
        }

        return [(int) $break->price_cents, (float) ($break->min_qty ?? 0)];
    }
}
