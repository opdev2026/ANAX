<?php

namespace App\Services\Pricing;

use App\Enums\LotStage;
use App\Enums\PriceListType;
use App\Events\CloseoutMarkdownApplied;
use App\Models\CloseoutReviewLine;
use App\Models\Lot;
use App\Models\LotMarkdown;
use App\Models\MarkdownRule;
use App\Models\Product;
use App\Models\User;
use App\Services\Expiry\ExpiryCloseoutException;
use App\Services\Expiry\LotStagingService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Markdowns and closeout prices on lots. A markdown is a percent off the list price (retail channel, per base unit),
 * so a second markdown replaces the first rather than compounding it. Prices are integer cents per base unit.
 */
class MarkdownService
{
    public function __construct(
        private PriceResolver $prices,
        private LotStagingService $staging,
    ) {}

    /**
     * The list price per base unit (retail channel), or null when the product has no price yet.
     */
    public function listBasePriceCents(Lot $lot): ?int
    {
        $lot->loadMissing('product.baseUnit');

        return $this->listBasePriceForProduct($lot->product);
    }

    /**
     * The retail list price of a product per base unit. Needs the product's baseUnit loaded.
     */
    public function listBasePriceForProduct(Product $product): ?int
    {
        $baseUnit = $product->baseUnit;

        if ($baseUnit === null) {
            return null;
        }

        return $this->prices->resolve($product, $baseUnit, 1, null, PriceListType::Retail, now())->unitPriceCents;
    }

    /**
     * Automatic markdown from a rule (nightly). Returns null when the lot already carries this rule's price or has no
     * list price to mark down from. A rule with move_to_closeout also moves the lot to Closeout.
     */
    public function applyRule(Lot $lot, MarkdownRule $rule, User $actor): ?LotMarkdown
    {
        $listPrice = $this->listBasePriceCents($lot);

        if ($listPrice === null) {
            return null;
        }

        $newPrice = (int) round($listPrice * (1 - (float) $rule->discount_percent / 100));
        $current = $lot->currentMarkdown()->first();

        if ($current !== null && (int) $current->markdown_rule_id === (int) $rule->getKey() && (int) $current->new_price_cents === $newPrice) {
            return null;
        }

        return DB::transaction(function () use ($lot, $rule, $actor, $listPrice, $newPrice, $current): LotMarkdown {
            $previous = $current?->new_price_cents ?? $listPrice;

            $current?->forceFill(['effective_to' => now()])->save();

            $markdown = LotMarkdown::query()->create([
                'lot_id' => $lot->getKey(),
                'markdown_rule_id' => $rule->getKey(),
                'previous_price_cents' => (int) $previous,
                'new_price_cents' => $newPrice,
                'discount_percent' => $rule->discount_percent,
                'effective_from' => now(),
                'applied_by' => null,
            ]);

            if ($rule->move_to_closeout) {
                $this->staging->moveToCloseout($actor, $lot, $newPrice);

                event(new CloseoutMarkdownApplied($lot->refresh(), $markdown));
            }

            return $markdown;
        });
    }

    /**
     * A manager's markdown, by percent off the list price or a new price per base unit. The change is attributed to the
     * user and, when given, to the closeout review line that decided it.
     *
     * @throws ExpiryCloseoutException
     */
    public function applyManual(User $user, Lot $lot, ?float $percent, ?int $newPriceCents = null, ?CloseoutReviewLine $line = null): LotMarkdown
    {
        Gate::forUser($user)->authorize('apply_lot_markdown');

        $listPrice = $this->listBasePriceCents($lot);

        if ($listPrice === null) {
            throw ExpiryCloseoutException::noPriceBase($lot->lot_number);
        }

        $price = $newPriceCents ?? ($percent === null ? null : (int) round($listPrice * (1 - $percent / 100)));

        if ($price === null || $price <= 0 || ($percent !== null && ($percent < 0 || $percent > 100))) {
            throw ExpiryCloseoutException::invalidPrice();
        }

        $discount = $percent ?? round((1 - $price / $listPrice) * 100, 4);
        $current = $lot->currentMarkdown()->first();

        return DB::transaction(function () use ($user, $lot, $line, $price, $discount, $listPrice, $current): LotMarkdown {
            $previous = $current?->new_price_cents ?? $listPrice;

            $current?->forceFill(['effective_to' => now()])->save();

            $markdown = LotMarkdown::query()->create([
                'lot_id' => $lot->getKey(),
                'markdown_rule_id' => null,
                'closeout_review_line_id' => $line?->getKey(),
                'previous_price_cents' => (int) $previous,
                'new_price_cents' => $price,
                'discount_percent' => $discount,
                'effective_from' => now(),
                'applied_by' => $user->getKey(),
            ]);

            if ($lot->stage === LotStage::Closeout) {
                $lot->forceFill(['closeout_price_cents' => $price])->save();
            }

            return $markdown;
        });
    }
}
