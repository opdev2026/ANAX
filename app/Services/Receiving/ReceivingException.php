<?php

namespace App\Services\Receiving;

use RuntimeException;

/**
 * A receiving rule was broken: no receivable order, a lot that does not add up, a bin that cannot take the stock.
 */
class ReceivingException extends RuntimeException
{
    public static function purchaseOrderNotReceivable(string $state): self
    {
        return new self("Goods can only be received against an order that is Sent or partly received, not {$state}.");
    }

    public static function receiptNotDraft(): self
    {
        return new self('Only a draft receipt can be changed or confirmed.');
    }

    public static function receiptNotConfirmed(): self
    {
        return new self('Only a confirmed receipt can be voided.');
    }

    public static function reasonRequired(): self
    {
        return new self('A reason is required.');
    }

    public static function receiptMovedFurther(): self
    {
        return new self('This receipt cannot be voided: stock from it has already moved on (put away, transferred, sold or decided on).');
    }

    /**
     * @param  list<string>  $labels
     */
    public static function awaitingApproval(array $labels): self
    {
        return new self('Waiting for Manager approval before this receipt can be confirmed: '.implode(', ', $labels).'.');
    }

    public static function lotsDoNotMatch(string $lineLabel, float $expected, float $entered): self
    {
        return new self("{$lineLabel} has {$entered} in lots but {$expected} received. Lots must add up to the received quantity.");
    }

    public static function damageExceedsReceived(string $lineLabel): self
    {
        return new self("Damaged quantity on {$lineLabel} is more than the quantity received.");
    }

    public static function barcodeNotFound(string $barcode): self
    {
        return new self("No product has the barcode {$barcode}. Link it with an internal label first.");
    }

    public static function quantityNotPositive(): self
    {
        return new self('The quantity must be more than zero.');
    }

    public static function noReceivingLocation(string $warehouseName): self
    {
        return new self("{$warehouseName} has no receiving location (RCV).");
    }

    public static function binNotAccepted(string $binCode, string $reason): self
    {
        return new self("Bin {$binCode} cannot take this stock: {$reason}.");
    }

    public static function unknownBin(string $code): self
    {
        return new self("No location matches {$code}.");
    }

    public static function putawayNotOpen(): self
    {
        return new self('This put-away task is already finished or cancelled.');
    }

    public static function decisionNotPending(): self
    {
        return new self('There is no pending shelf-life decision for this lot.');
    }

    public static function closeoutPriceRequired(): self
    {
        return new self('Enter a closeout price to accept this lot as closeout.');
    }

    public static function reasonRequiredForReject(): self
    {
        return new self('Give a reason for rejecting this lot.');
    }
}
