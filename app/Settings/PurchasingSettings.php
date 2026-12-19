<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class PurchasingSettings extends Settings
{
    /** A PO line whose unit cost rises by more than this percent over the last purchase cost is flagged. */
    public float $cost_increase_alert_percent;

    /** Days of stock a reorder covers beyond the vendor's lead time. */
    public int $review_days;

    /** Days of stock movements averaged into sales velocity. */
    public int $sales_velocity_days;

    public static function group(): string
    {
        return 'purchasing';
    }
}
