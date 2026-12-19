<?php

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class InventorySettings extends Settings
{
    /** CostingMethod value: weighted_average or fifo. */
    public string $costing_method;

    /** Set by the first receipt; the costing method cannot change afterwards. */
    public bool $costing_locked;

    public static function group(): string
    {
        return 'inventory';
    }
}
