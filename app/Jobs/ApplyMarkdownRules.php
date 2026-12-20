<?php

namespace App\Jobs;

use App\Enums\LotStage;
use App\Enums\MarkdownTrigger;
use App\Models\Lot;
use App\Models\MarkdownRule;
use App\Models\Product;
use App\Services\Pricing\MarkdownService;
use App\Support\Scheduling\SystemActor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Nightly (01:30, after staging): applies the days-to-expiry markdown rules to dated lots that hold stock. Each lot takes
 * the rule with the smallest threshold that still covers its days left, product rules before category rules before
 * global ones. Idempotent: a lot already on that rule's price is left alone.
 */
class ApplyMarkdownRules implements ShouldQueue
{
    use Queueable;

    public function handle(MarkdownService $markdowns): void
    {
        $rules = MarkdownRule::query()
            ->active()
            ->where('trigger', MarkdownTrigger::DaysToExpiry->value)
            ->orderBy('threshold_days')
            ->orderBy('id')
            ->get();

        if ($rules->isEmpty()) {
            return;
        }

        $actor = SystemActor::user();

        Lot::query()
            ->with(['product.category', 'product.baseUnit'])
            ->whereIn('stage', [LotStage::Available->value, LotStage::ShortDated->value, LotStage::Closeout->value])
            ->whereNotNull('expires_on')
            ->whereHas('balances', fn (Builder $balances) => $balances
                ->where('status', 'available')
                ->where('qty_on_hand', '>', 0))
            ->chunkById(200, function (Collection $lots) use ($rules, $markdowns, $actor): void {
                foreach ($lots as $lot) {
                    $rule = $this->ruleFor($lot, $rules);

                    if ($rule !== null) {
                        $markdowns->applyRule($lot, $rule, $actor);
                    }
                }
            });
    }

    /**
     * @param  \Illuminate\Support\Collection<int, MarkdownRule>  $rules
     */
    private function ruleFor(Lot $lot, \Illuminate\Support\Collection $rules): ?MarkdownRule
    {
        $days = $lot->days_to_expiry;
        $product = $lot->product;

        if ($days === null || $days < 0 || $product === null) {
            return null;
        }

        $applicable = $rules
            ->filter(fn (MarkdownRule $rule): bool => (int) $rule->threshold_days >= $days)
            ->filter(fn (MarkdownRule $rule): bool => $rule->applies_to_type === null || $rule->applies_to_type === $this->productType($product))
            ->filter(fn (MarkdownRule $rule): bool => match (true) {
                $rule->product_id !== null => (int) $rule->product_id === (int) $product->getKey(),
                $rule->category_id !== null => (int) $rule->category_id === (int) $product->category_id,
                default => true,
            });

        return $applicable
            ->sortBy(fn (MarkdownRule $rule): array => [
                $rule->product_id !== null ? 0 : ($rule->category_id !== null ? 1 : 2),
                (int) $rule->threshold_days,
                (int) $rule->getKey(),
            ])
            ->first();
    }

    private function productType(Product $product): string
    {
        $type = $product->type;

        return $type instanceof \BackedEnum ? (string) $type->value : (string) $type;
    }
}
