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

    public static function group(): string
    {
        return 'inventory';
    }
}
