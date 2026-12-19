<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class ReceivingSettings extends Settings
{
    /** A receipt may exceed the ordered quantity by this percent before the over-receipt approval is needed. */
    public float $over_receipt_tolerance_percent;

    /** Minimum remaining shelf life used when the product sets none. Null means no check. */
    public ?int $default_min_shelf_life_days;

    public static function group(): string
    {
        return 'receiving';
    }
}
