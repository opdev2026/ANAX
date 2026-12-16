<?php

namespace App\Services\Vendors;

use RuntimeException;

class VendorException extends RuntimeException
{
    public static function holdReasonRequired(): self
    {
        return new self('A reason is required to place a vendor on hold.');
    }

    public static function notOnHold(): self
    {
        return new self('Only a vendor that is on hold can have its hold released.');
    }

    public static function unitDoesNotBelongToProduct(): self
    {
        return new self('The vendor unit must belong to the product it prices.');
    }

    public static function costDateNotAfterCurrent(): self
    {
        return new self('A new vendor cost must take effect after the current cost for this unit.');
    }
}
