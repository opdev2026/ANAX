<?php

namespace App\Jobs;

use App\Services\Closeout\CloseoutReviewService;
use App\Settings\InventorySettings;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Runs daily at 06:00 and generates the closeout review only on the weekday set in InventorySettings (Monday by default).
 * Idempotent: a week that already has a review gets none.
 */
class GenerateCloseoutReview implements ShouldQueue
{
    use Queueable;

    public function handle(CloseoutReviewService $reviews, InventorySettings $settings): void
    {
        if (strtolower(now()->englishDayOfWeek) !== strtolower($settings->closeout_review_weekday)) {
            return;
        }

        $reviews->generate(now());
    }
}
