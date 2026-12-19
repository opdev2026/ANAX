<?php

namespace App\Services\InventoryControl;

use RuntimeException;

/**
 * A rule of inventory control was broken (wrong state, same person recounting, missing photo, ...). The message is
 * shown to the user as it is.
 */
class InventoryControlException extends RuntimeException
{
    public static function invalidState(string $document, string $current): self
    {
        return new self("This {$document} is {$current} and cannot take that step.");
    }

    public static function noLines(string $document): self
    {
        return new self("Add at least one line to the {$document} first.");
    }

    public static function quantityNotPositive(): self
    {
        return new self('The quantity must be greater than zero.');
    }

    public static function locationNotInWarehouse(string $locationCode, string $warehouseName): self
    {
        return new self("Location {$locationCode} is not in {$warehouseName}.");
    }

    public static function lotRequired(string $productSku): self
    {
        return new self("Choose the lot of {$productSku} for every line.");
    }

    public static function photoRequired(): self
    {
        return new self('This reason needs a photo of the stock before it can be submitted. Attach one first.');
    }

    public static function recipientRequired(): self
    {
        return new self('Samples and donations need a recipient name.');
    }

    public static function variancesNeedReason(): self
    {
        return new self('Give every variance line a reason code before approving the count.');
    }

    public static function approvalAlreadyRequested(): self
    {
        return new self('An approval is already waiting for this document.');
    }

    public static function alreadyCounted(): self
    {
        return new self('This line has already been counted. A second count must be requested from a manager.');
    }

    public static function needsRecount(): self
    {
        return new self('This line is waiting for a recount by a different person.');
    }

    public static function recountBySameCounter(): self
    {
        return new self('A recount must be made by a different person from the first count.');
    }

    public static function recountAssignedElsewhere(): self
    {
        return new self('This recount is assigned to someone else.');
    }

    public static function linesNotCounted(int $count): self
    {
        return new self("{$count} line(s) still need a count or a recount before the count goes to review.");
    }

    public static function notCountable(): self
    {
        return new self('This line is final and cannot be counted again.');
    }

    public static function noCountedQuantity(): self
    {
        return new self('This line has no counted quantity yet.');
    }

    public static function notAKit(string $sku): self
    {
        return new self("{$sku} is not a kit. Mark the product as a kit before giving it components.");
    }

    public static function kitComponentInvalid(string $reason): self
    {
        return new self($reason);
    }

    public static function insufficientComponents(string $componentSku, float $shortBy): self
    {
        return new self("Not enough {$componentSku} to build the kits: short by {$shortBy}.");
    }

    public static function noKitComponents(string $sku): self
    {
        return new self("{$sku} has no components yet.");
    }

    public static function breakNotLarger(): self
    {
        return new self('A break must go from a larger unit to a smaller one (carton to piece).');
    }

    public static function repackNotWholeUnits(float $pieces, float $factor): self
    {
        return new self("{$pieces} pieces do not make whole units of {$factor} pieces.");
    }

    public static function transferLineOutOfRange(float $sent, float $received): self
    {
        return new self("Received {$received} is more than the {$sent} sent.");
    }

    public static function transferHasOpenVariance(): self
    {
        return new self('The transfer still has a shortfall to resolve.');
    }

    public static function noTransitLocation(string $warehouseName): self
    {
        return new self("{$warehouseName} has no in-transit location.");
    }

    public static function notOnBinGroup(string $documentNumber): self
    {
        return new self("{$documentNumber} is not in the warehouse you can see.");
    }

    public static function wrongBin(string $expectedCode): self
    {
        return new self("Scan the bin {$expectedCode} for this task.");
    }
}
