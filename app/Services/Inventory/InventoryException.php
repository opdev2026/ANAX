<?php

namespace App\Services\Inventory;

use RuntimeException;

/**
 * A stock rule was broken (frozen location, status not accepted, discontinued product, ...).
 */
class InventoryException extends RuntimeException
{
    public static function quantityNotPositive(): self
    {
        return new self('A stock movement must move a positive quantity.');
    }

    public static function productDiscontinued(): self
    {
        return new self('A discontinued product cannot be received, moved or issued.');
    }

    public static function lotDoesNotBelongToProduct(): self
    {
        return new self('The lot belongs to a different product.');
    }

    public static function locationFrozen(string $locationCode): self
    {
        return new self("Location {$locationCode} is frozen for a count; stock cannot be moved into or out of it.");
    }

    public static function locationInactive(string $locationCode): self
    {
        return new self("Location {$locationCode} is inactive.");
    }

    public static function statusNotAccepted(string $locationCode, string $status): self
    {
        return new self("Location {$locationCode} does not accept {$status} stock.");
    }

    public static function lotNotSellable(string $lotNumber): self
    {
        return new self("Lot {$lotNumber} is not sellable in its current stage and cannot be made available.");
    }

    public static function lotOnHold(string $lotNumber): self
    {
        return new self("Lot {$lotNumber} is on hold and cannot be made available until the hold is released.");
    }

    public static function unitCostRequired(): self
    {
        return new self('A receipt needs a unit cost.');
    }

    public static function noChange(): self
    {
        return new self('The movement would not change any balance.');
    }

    public static function reasonRequired(): self
    {
        return new self('A reason is required for this change.');
    }

    public static function alreadyReversed(): self
    {
        return new self('This movement has already been reversed, or is itself a reversal.');
    }

    public static function lotNumberRequired(): self
    {
        return new self('This product is lot tracked: a vendor lot number is required.');
    }

    public static function expiryRequired(): self
    {
        return new self('This product tracks expiry: an expiry date is required.');
    }

    public static function lotNotOnHold(): self
    {
        return new self('Only a lot that is on hold can have its hold released.');
    }

    public static function locationIsNotSystem(): self
    {
        return new self('Only system locations can be created automatically.');
    }

    public static function tooManyLocations(int $limit): self
    {
        return new self("A location range can create at most {$limit} locations at once.");
    }

    public static function invalidRange(string $name): self
    {
        return new self("The {$name} range is invalid: the end must not be before the start.");
    }

    public static function palletHasNoStock(): self
    {
        return new self('This pallet holds no stock.');
    }

    public static function costingLocked(): self
    {
        return new self('The costing method is locked because stock has already been received.');
    }

    public static function palletNotMovable(string $palletCode): self
    {
        return new self("Pallet {$palletCode} is dissolved or shipped and cannot be moved.");
    }

    public static function lotHasNoStockToHold(string $lotNumber): self
    {
        return new self("Lot {$lotNumber} has no stock to put on hold.");
    }
}
