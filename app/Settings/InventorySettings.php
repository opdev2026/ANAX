<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class InventorySettings extends Settings
{
    /** CostingMethod value: weighted_average or fifo. */
    public string $costing_method;

    /** Set by the first receipt; the costing method cannot change afterwards. */
    public bool $costing_locked;

    /** A counted line whose variance exceeds this percent of the expected quantity is recounted by someone else. */
    public float $count_tolerance_percent;

    /** A counted line whose variance is worth more than this (cents) is recounted by someone else. */
    public int $count_tolerance_value_cents;

    /** Adjustments, count variances and disposals worth more than this (cents) need the Owner to approve. */
    public int $adjustment_approval_value_cents;

    /** Lots with no category threshold are staged ShortDated at or below this many days to expiry. */
    public int $short_dated_days_default;

    /** Lots are staged Closeout at or below this many days to expiry (when the category sets no threshold). */
    public int $closeout_days_default;

    /** Days to expiry at which the expiry-approaching alert fires. */
    public array $expiry_alert_days;

    /** A product with no expiry and no sale for this many days is on the slow-moving list. */
    public int $slow_moving_days;

    /** The day of the week the closeout review is generated (lower-case English name). */
    public string $closeout_review_weekday;

    public static function group(): string
    {
        return 'inventory';
    }
}
