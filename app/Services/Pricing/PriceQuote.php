<?php

namespace App\Services\Pricing;

use App\Enums\PriceListType;

/**
 * The price PriceResolver found for one product unit, with the list it came from.
 */
final readonly class PriceQuote
{
    /**
     * @param  'customer'|'channel'|'parent'|'markdown'|'closeout'|null  $source  Which level of the lookup supplied the price.
     */
    public function __construct(
        public int $productUnitId,
        public ?int $unitPriceCents,
        public ?int $priceListId,
        public ?string $priceListName,
        public ?string $source,
        public ?float $appliedBreakMinQty,
        public ?int $minimumUnitPriceCents,
        public bool $isTaxInclusive,
        public PriceListType $channel,
    ) {}

    public static function notFound(int $productUnitId, PriceListType $channel): self
    {
        return new self($productUnitId, null, null, null, null, null, null, false, $channel);
    }

    public function found(): bool
    {
        return $this->unitPriceCents !== null;
    }

    public function isBelowMinimum(): bool
    {
        return $this->unitPriceCents !== null
            && $this->minimumUnitPriceCents !== null
            && $this->unitPriceCents < $this->minimumUnitPriceCents;
    }
}
