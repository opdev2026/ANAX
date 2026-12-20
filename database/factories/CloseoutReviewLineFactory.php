<?php

namespace Database\Factories;

use App\Enums\CloseoutAction;
use App\Models\CloseoutReview;
use App\Models\CloseoutReviewLine;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CloseoutReviewLine>
 */
class CloseoutReviewLineFactory extends Factory
{
    /**
     * @var class-string<CloseoutReviewLine>
     */
    protected $model = CloseoutReviewLine::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'closeout_review_id' => CloseoutReview::factory(),
            'lot_id' => null,
            'product_id' => Product::factory(),
            'qty_base' => 10,
            'unit_cost_cents' => 500,
            'current_price_cents' => 900,
            'days_to_expiry' => 45,
            'days_without_sale' => null,
            'suggested_action' => CloseoutAction::Markdown,
            'chosen_action' => null,
        ];
    }
}
