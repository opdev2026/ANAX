<?php

namespace Database\Factories;

use App\Models\CloseoutReview;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CloseoutReview>
 */
class CloseoutReviewFactory extends Factory
{
    /**
     * @var class-string<CloseoutReview>
     */
    protected $model = CloseoutReview::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'week_starting' => now()->startOfWeek()->toDateString(),
            'state' => CloseoutReview::STATE_OPEN,
        ];
    }

    public function completed(): static
    {
        return $this->state(fn (): array => ['state' => CloseoutReview::STATE_COMPLETED, 'completed_at' => now()]);
    }
}
