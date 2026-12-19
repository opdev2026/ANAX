<?php

namespace App\Services\Purchasing;

use RuntimeException;

/**
 * A purchasing rule was broken: vendor on hold, expired agreement, illegal state change, and similar.
 */
class PurchasingException extends RuntimeException
{
    public static function vendorNotAcceptingOrders(string $vendorName): self
    {
        return new self("{$vendorName} is not active, so no purchase order can be raised for it.");
    }

    public static function productNotBuyable(string $productName): self
    {
        return new self("{$productName} is not active or has no purchasable unit.");
    }

    public static function unitNotBuyable(string $productName): self
    {
        return new self("The unit chosen for {$productName} is not marked as buyable.");
    }

    public static function agreementExpired(string $productName): self
    {
        return new self("{$productName} is covered only by expired distribution agreements.");
    }

    public static function missingUnitCost(string $productName): self
    {
        return new self("Enter a unit cost for {$productName}: the vendor price list has none for that unit.");
    }

    public static function noLines(): self
    {
        return new self('A purchase order needs at least one line.');
    }

    public static function invalidTransition(string $from, string $to): self
    {
        return new self("A purchase order cannot move from {$from} to {$to}.");
    }

    public static function notEditable(): self
    {
        return new self('Only a draft purchase order can be changed. Use Revise for a sent or approved order.');
    }

    public static function reasonRequired(): self
    {
        return new self('A reason is required.');
    }

    public static function cancelBlockedByReceipt(): self
    {
        return new self('This purchase order has receipts, so it cannot be cancelled. Short close it instead.');
    }

    public static function noRecipients(): self
    {
        return new self('No vendor contact is marked to receive purchase orders, and no recipient was given.');
    }

    public static function notAwaitingApproval(): self
    {
        return new self('This purchase order is not waiting for approval.');
    }

    public static function creatorCannotApprove(): self
    {
        return new self('You cannot approve a purchase order you created.');
    }

    public static function receiptExceedsOpenQty(string $lineLabel): self
    {
        return new self("More than the open quantity was received on {$lineLabel}.");
    }

    public static function billExceedsReceived(string $lineLabel): self
    {
        return new self("More than the received quantity was billed on {$lineLabel}.");
    }

    public static function depositExceedsTotal(): self
    {
        return new self('Deposits cannot be more than the purchase order total.');
    }

    public static function depositNotAllowed(string $state): self
    {
        return new self("A deposit cannot be recorded on a purchase order that is {$state}.");
    }

    public static function amountNotPositive(): self
    {
        return new self('The amount must be more than zero.');
    }

    public static function quantityNotPositive(): self
    {
        return new self('The quantity must be more than zero.');
    }

    public static function lineHasReceipts(string $lineLabel): self
    {
        return new self("{$lineLabel} has receipts or bills, so it cannot be removed. Reduce it to what was already received instead.");
    }

    public static function quantityBelowReceived(string $lineLabel): self
    {
        return new self("{$lineLabel} cannot go below what was already received or cancelled.");
    }

    public static function lineNotOnOrder(string $lineLabel): self
    {
        return new self("{$lineLabel} does not belong to this purchase order.");
    }
}
